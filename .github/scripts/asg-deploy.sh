#!/usr/bin/env bash
# asg-deploy.sh <staging|prod> <image-tag | rollback>
#   1. migrate ONCE: lk-migrate <tag> on one running instance (SSM Run Command). Failure stops here, nothing changed.
#   2. write the tag to Parameter Store (.../image_tag, old value kept in .../previous_tag)
#   3. rolling instance refresh (launch new, wait for ALB health, then terminate old)
#   4. refresh failed -> write the old tag back and refresh again
set -euo pipefail
ENVN="$1"; TAG="$2"
PROJECT="${PROJECT:-launchkit-3t}"
ASG="$PROJECT-$ENVN"; P="/$PROJECT/$ENVN"
getp() { aws ssm get-parameter --name "$P/$1" --query Parameter.Value --output text; }
putp() { aws ssm put-parameter --name "$P/$1" --value "$2" --type String --overwrite >/dev/null; }

busy=$(aws autoscaling describe-instance-refreshes --auto-scaling-group-name "$ASG" --max-records 5 \
  --query "InstanceRefreshes[?Status=='Pending'||Status=='InProgress'||Status=='Cancelling'].InstanceRefreshId" --output text)
[ -z "$busy" ] || { echo "an instance refresh is already running ($busy). Wait for it, then run the deploy again."; exit 1; }

refresh() {
  local id st pct
  id=$(aws autoscaling start-instance-refresh --auto-scaling-group-name "$ASG" --query InstanceRefreshId --output text)
  echo "instance refresh $id started"
  for i in $(seq 1 180); do                       # 45 minutes
    sleep 15
    read -r st pct <<<"$(aws autoscaling describe-instance-refreshes --auto-scaling-group-name "$ASG" --instance-refresh-ids "$id" \
      --query 'InstanceRefreshes[0].[Status,PercentageComplete]' --output text)"
    echo "  refresh: $st ${pct:-0}%"
    case "$st" in
      Successful) return 0 ;;
      Failed|Cancelled|RollbackFailed|RollbackSuccessful) return 1 ;;
    esac
  done
  return 1
}

CUR="$(getp image_tag)"
if [ "$TAG" = "rollback" ]; then
  PREV="$(getp previous_tag)"
  [ "$PREV" != "none" ] || { echo "no previous tag recorded"; exit 1; }
  echo "rollback: $CUR -> $PREV"
  putp previous_tag "$CUR"; putp image_tag "$PREV"
  refresh
  exit $?
fi
[ "$TAG" != "$CUR" ] || { echo "$TAG is already the wanted version"; exit 0; }
echo "deploy $TAG to $ENVN (current: $CUR)"

# 1. migrate once, with the new image, on one running instance
IID=$(aws ec2 describe-instances \
  --filters "Name=tag:Environment,Values=$ENVN" "Name=tag:Name,Values=$ASG" "Name=instance-state-name,Values=running" \
  --query 'Reservations[].Instances[].InstanceId | [0]' --output text)
[ "$IID" != "None" ] || { echo "no running instance in $ASG"; exit 1; }
CMD_ID=$(aws ssm send-command --instance-ids "$IID" --document-name AWS-RunShellScript \
  --comment "migrate $TAG" --timeout-seconds 1800 \
  --parameters "commands=[\"/usr/local/bin/lk-migrate $TAG\"]" --query Command.CommandId --output text)
echo "migration command $CMD_ID on $IID"
STATUS=InProgress
for i in $(seq 1 360); do                         # 30 minutes
  sleep 5
  STATUS=$(aws ssm get-command-invocation --command-id "$CMD_ID" --instance-id "$IID" --query Status --output text 2>/dev/null || echo Pending)
  case "$STATUS" in Pending|InProgress|Delayed) ;; *) break ;; esac
done
aws ssm get-command-invocation --command-id "$CMD_ID" --instance-id "$IID" --query StandardOutputContent --output text
aws ssm get-command-invocation --command-id "$CMD_ID" --instance-id "$IID" --query StandardErrorContent --output text >&2
[ "$STATUS" = "Success" ] || { echo "migration $STATUS: nothing was deployed, the running version is unchanged"; exit 1; }

# 2 + 3. new tag, rolling replacement
putp previous_tag "$CUR"
putp image_tag "$TAG"
if ! refresh; then
  echo "!! new instances did not become healthy. Putting $CUR back."
  putp image_tag "$CUR"
  refresh || echo "!! rollback refresh also failed: check ./scripts/env.sh $ENVN status and the log group"
  exit 1
fi
echo "deployed $TAG to $ENVN"
