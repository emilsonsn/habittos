@php($canManage = $workspace->allows(auth()->user(), \App\Enums\Permission::GoalsManage))
<div class="goal-detail-shell">
    <header class="goal-detail-topbar">
        <span id="goal-dialog-title">Detalhes da meta <span class="goal-detail-period">/ {{ $selectedGoal->periodLabel() }}</span></span>
        <button type="button" class="icon-close" wire:click="closeForm" aria-label="Fechar detalhes da meta">×</button>
    </header>
    <div class="goal-detail-body">
        <div class="goal-detail-icon" aria-hidden="true">⚑</div>
        <form wire:submit="saveGoal" id="goal-details-form">
            <fieldset class="goal-form-fields" @disabled(!$canManage)>
                @if ($canManage)
                    <label class="sr-only" for="goal-detail-title">Nome da meta</label>
                    <input id="goal-detail-title" class="goal-page-title" wire:model="form.title" maxlength="200" required>
                @else
                    <h2 class="goal-page-title">{{ $selectedGoal->title }}</h2>
                @endif
                <div class="goal-detail-properties">
                    <label>Status<select class="goal-status {{ $form['status'] }}" wire:model="form.status">
                        @foreach (\App\Enums\GoalStatus::options() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select></label>
                    <label>Prioridade<select class="goal-priority {{ $form['priority'] }}" wire:model="form.priority">
                        @foreach (\App\Enums\GoalPriority::options() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select></label>
                    <label>Feito (%)<input type="number" wire:model="form.progress_percent" min="0" max="100" step="0.01" required></label>
                    <div class="goal-detail-progress"><span>Progresso</span>@include('goals.progress', ['goal' => $selectedGoal])</div>
                    <label class="goal-detail-category">Categoria<select wire:model="form.category"><option value="">Sem categoria</option>
                        @foreach ($categoryOptions as $category)<option value="{{ $category }}">{{ $category }}</option>@endforeach
                    </select></label>
                    <label class="goal-detail-deadline">Prazo<input type="date" wire:model="form.due_date"></label>
                    @if ($period !== 'annual')
                        <label class="goal-detail-parent">Meta maior<select wire:model="form.parent_id"><option value="">Sem vínculo</option>
                            @foreach ($parentOptions as $parent)<option value="{{ $parent->id }}">{{ $parent->title }} · {{ $parent->periodLabel() }}</option>@endforeach
                        </select></label>
                    @endif
                </div>
            </fieldset>
        </form>
        <section class="goal-discussion" aria-labelledby="goal-discussion-title">
            <h3 id="goal-discussion-title">Discussões <span class="count">{{ $selectedGoal->comments_count }}</span></h3>
            <div class="goal-comments" aria-live="polite">
                @forelse ($comments as $comment)
                    <article class="goal-comment" wire:key="goal-comment-{{ $comment->id }}">
                        <span class="goal-comment-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($comment->author?->name ?? '?', 0, 1)) }}</span>
                        <div class="goal-comment-content">
                            <div class="goal-comment-heading"><strong>{{ $comment->author?->name ?? 'Usuário removido' }}</strong><time datetime="{{ $comment->created_at->toIso8601String() }}" title="{{ $comment->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}">{{ $comment->created_at->timezone(config('app.timezone'))->locale('pt_BR')->translatedFormat('d \d\e M, H:i') }}</time>
                                @if ($canManage)<button type="button" class="goal-comment-delete text-button danger" wire:click="deleteComment({{ $comment->id }})" wire:loading.attr="disabled" wire:target="deleteComment" aria-label="Remover comentário de {{ $comment->author?->name ?? 'usuário removido' }}" data-confirm="Este comentário será excluído definitivamente." data-confirm-title="Remover comentário?" data-confirm-label="Remover comentário">Remover</button>@endif
                            </div>
                            <p>{{ $comment->body }}</p>
                        </div>
                    </article>
                @empty
                    <p class="goal-comments-empty muted">Registre suas conquistas, ajustes e próximos passos.</p>
                @endforelse
            </div>
            @if ($comments->hasPages())
                <nav class="goal-comment-pagination" aria-label="Paginação dos comentários">
                    <button type="button" class="text-button" wire:click="previousPage('commentsPage')" @disabled($comments->onFirstPage())>Mais recentes</button>
                    <span>{{ $comments->currentPage() }} / {{ $comments->lastPage() }}</span>
                    <button type="button" class="text-button" wire:click="nextPage('commentsPage')" @disabled(!$comments->hasMorePages())>Mais antigos</button>
                </nav>
            @endif
            @if ($canManage)
                <form class="goal-comment-composer" wire:submit="addComment">
                    <span class="goal-comment-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                    <div>
                        <label class="sr-only" for="goal-comment-body">Adicionar um comentário</label>
                        <textarea id="goal-comment-body" wire:model="commentBody" placeholder="Adicionar um comentário…" rows="2" maxlength="5000" required></textarea>
                        @error('commentBody')<span class="field-error" role="alert">{{ $message }}</span>@enderror
                        <div class="goal-comment-submit"><small>Suas anotações acompanham esta meta.</small><button type="submit" class="button secondary" wire:loading.attr="disabled" wire:target="addComment">Comentar</button></div>
                    </div>
                </form>
            @endif
        </section>
        <section class="goal-detail-description" aria-label="Descrição da meta">
            <x-rich-text-editor model="form.description" label="Detalhes e métricas de sucesso" editor-id="goal-detail-description" :optional="true" :value="$form['description'] ?? ''" :readonly="!$canManage" />
        </section>
        @foreach ($errors->getMessages() as $field => $messages)
            @if (str_starts_with($field, 'form.'))
                @foreach ($messages as $error)<p class="field-error" role="alert">{{ $error }}</p>@endforeach
            @endif
        @endforeach
    </div>
    <footer class="goal-detail-footer">
        @if ($canManage)
            <button type="button" class="text-button danger" wire:click="deleteGoal({{ $editingId }})" data-confirm="A meta e seus comentários serão excluídos definitivamente. As metas vinculadas serão preservadas, sem o vínculo." data-confirm-title="Excluir meta?" data-confirm-label="Excluir meta" data-confirm-subject="{{ $selectedGoal->title }}" wire:loading.attr="disabled">Excluir meta</button>
            <div class="actions"><button type="button" class="button secondary" wire:click="closeForm">Cancelar</button><button type="submit" form="goal-details-form" class="button" wire:loading.attr="disabled" wire:target="saveGoal">Salvar alterações</button></div>
        @else
            <button type="button" class="button secondary" wire:click="closeForm">Fechar</button>
        @endif
    </footer>
</div>
