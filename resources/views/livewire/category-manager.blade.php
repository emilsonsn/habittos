<div>
    @if ($open)
        @php($typeLabel = mb_strtolower(\App\Enums\EntryType::from($type)->label()))
        <dialog class="app-dialog category-manager-dialog" wire:ignore.self wire:key="category-manager-{{ $dialogVersion }}"
            aria-labelledby="category-manager-title" x-data x-init="$nextTick(() => $el.showModal())" @cancel.prevent="$wire.close()">
            <div class="dialog-content form-stack">
                <div class="dialog-top">
                    <div><span class="eyebrow">CADA REGISTRO NO SEU LUGAR</span>
                        <h2 id="category-manager-title">Categorias</h2>
                    </div>
                    <button type="button" class="icon-close" wire:click="close" aria-label="Fechar">×</button>
                </div>
                <div class="entry-types" role="radiogroup" aria-label="Tipo de registro">
                    @foreach (\App\Enums\EntryType::options() as $value => $label)
                        <label><input type="radio" name="category-manager-type" wire:model.live="type"
                                value="{{ $value }}"><span>{{ $label }}</span></label>
                    @endforeach
                </div>
                @if ($feedback)
                    <div class="notice success" role="status" wire:key="category-feedback-{{ md5($feedback) }}">{{ $feedback }}</div>
                @endif
                <form wire:submit="create" class="category-create">
                    <label class="sr-only" for="category-new-name">Nova categoria de {{ $typeLabel }}</label>
                    <input id="category-new-name" wire:model="newName" maxlength="80" required
                        placeholder="Nova categoria de {{ $typeLabel }}" autofocus>
                    <button class="button secondary" wire:loading.attr="disabled" wire:target="create">Adicionar</button>
                </form>
                @error('newName')
                    <span class="field-error" role="alert">{{ $message }}</span>
                @enderror
                @if ($categories->isEmpty())
                    <p class="muted category-empty">Nenhuma categoria de {{ $typeLabel }} ainda.</p>
                @else
                    <ul class="category-list">
                        @foreach ($categories as $category)
                            <li wire:key="category-{{ $category->id }}">
                                @if ($editingId === $category->id)
                                    <form wire:submit="saveEditing" class="category-edit">
                                        <label class="sr-only" for="category-edit-{{ $category->id }}">Nome da categoria</label>
                                        <input id="category-edit-{{ $category->id }}" wire:model="editingName" maxlength="80" required
                                            x-init="$el.focus(); $el.select()" @keydown.escape.prevent.stop="$wire.cancelEditing()">
                                        <button class="button secondary" wire:loading.attr="disabled" wire:target="saveEditing">Salvar</button>
                                        <button type="button" class="text-button" wire:click="cancelEditing">Cancelar</button>
                                    </form>
                                    @error('editingName')
                                        <span class="field-error" role="alert">{{ $message }}</span>
                                    @enderror
                                @else
                                    <div class="category-name">
                                        <strong>{{ $category->name }}</strong>
                                        <small>{{ $category->entries_count }} {{ $category->entries_count === 1 ? 'lançamento' : 'lançamentos' }}</small>
                                    </div>
                                    <button type="button" class="indicator-pencil" wire:click="startEditing({{ $category->id }})"
                                        aria-label="Renomear {{ $category->name }}" title="Renomear"><x-icon name="pencil" /></button>
                                    <button type="button" class="indicator-pencil category-delete" wire:click="delete({{ $category->id }})"
                                        aria-label="Excluir {{ $category->name }}" title="Excluir"
                                        data-confirm="{{ $category->entries_count > 0
                                            ? ($category->entries_count === 1 ? 'O lançamento que usa esta categoria ficará' : "Os {$category->entries_count} lançamentos que usam esta categoria ficarão").' sem categoria. Eles não serão apagados.'
                                            : 'A categoria será excluída. Nenhum lançamento a utiliza.' }}"
                                        data-confirm-title="Excluir categoria?" data-confirm-label="Excluir categoria"
                                        data-confirm-subject="{{ $category->name }}"><x-icon name="trash" /></button>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div class="dialog-actions">
                    <button type="button" class="button" wire:click="close">Concluir</button>
                </div>
            </div>
        </dialog>
    @endif
</div>
