#!/usr/bin/env bash
# ssm-deploy.sh <environment-name: staging|prod> <image-tag|rollback>
# Runs lk-deploy on the instance tagged Name=launchkit-<env>, waits, prints the output, fails if it failed.
set -euo pipefail
ENVN="$1"; TAG="$2"
IID=$(aws ec2 describe-instances \
  --filters "Name=tag:Name,Values=launchkit-$ENVN" "Name=instance-state-name,Values=running" \
  --query 'Reservations[0].Instances[0].InstanceId' --output text)
[ "$IID" != "None" ] || { echo "no running instance launchkit-$ENVN"; exit 1; }

CMD_ID=$(aws ssm send-command --instance-ids "$IID" --document-name AWS-RunShellScript \
  --comment "deploy $TAG" --timeout-seconds 900 \
  --parameters "commands=[\"/usr/local/bin/lk-deploy $TAG\"]" \
  --query Command.CommandId --output text)
echo "command $CMD_ID on $IID"
STATUS=InProgress
for i in $(seq 1 180); do   # up to 15 minutes
  sleep 5
  STATUS=$(aws ssm get-command-invocation --command-id "$CMD_ID" --instance-id "$IID" --query Status --output text 2>/dev/null || echo Pending)
  case "$STATUS" in Pending|InProgress|Delayed) ;; *) break ;; esac
done
aws ssm get-command-invocation --command-id "$CMD_ID" --instance-id "$IID" --query StandardOutputContent --output text
aws ssm get-command-invocation --command-id "$CMD_ID" --instance-id "$IID" --query StandardErrorContent --output text >&2
echo "status: $STATUS"
[ "$STATUS" = "Success" ]
