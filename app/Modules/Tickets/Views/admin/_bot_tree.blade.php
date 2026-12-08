<ul class="list-unstyled mb-0 {{ $depth ? 'ms-4 border-start ps-3' : '' }}">
    @foreach ($tree[$parent] ?? [] as $node)
        <li class="py-1">
            <div @class([
                'd-flex align-items-center gap-2 rounded px-2 py-1',
                'bg-primary-subtle' => $edit?->id === $node->id,
                'opacity-50' => !$node->is_active,
            ])>
                <i class="bi bi-{{ $icons[$node->type] ?? 'circle' }} text-secondary"></i>
                <a href="{{ route('admin.tickets.bot', $q(['edit' => $node->id])) }}#editor"
                    class="fw-semibold text-decoration-none">{{ $node->label }}</a>
                <small
                    class="text-secondary me-auto">{{ \App\Modules\Tickets\Models\ChatBotNode::TYPES[$node->type] ?? $node->type }}</small>
                <form method="POST" action="{{ route('admin.tickets.bot.move', $node) }}" class="d-flex">
                    @csrf
                    <button name="direction" value="up" class="btn btn-sm btn-link text-secondary p-0 px-1"
                        title="{{ __('Up') }}" @disabled($loop->first)><i class="bi bi-arrow-up"></i></button>
                    <button name="direction" value="down" class="btn btn-sm btn-link text-secondary p-0 px-1"
                        title="{{ __('Down') }}" @disabled($loop->last)><i
                            class="bi bi-arrow-down"></i></button>
                </form>
                <form method="POST" action="{{ route('admin.tickets.bot.destroy', $node) }}"
                    data-confirm="{{ __('Delete “:label” and its sub-buttons?', ['label' => $node->label]) }}">
                    @csrf @method('DELETE')
                    <button class="btn btn-sm btn-link text-danger p-0 px-1" title="{{ __('Delete') }}"><i
                            class="bi bi-trash"></i></button>
                </form>
            </div>
            @if (isset($tree[$node->id]))
                @include('tickets::admin._bot_tree', ['parent' => $node->id, 'depth' => $depth + 1])
            @endif
        </li>
    @endforeach
</ul>
