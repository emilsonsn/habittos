<div class="panel settings-link" @if ($url) wire:poll.3s @endif>
    @if ($link)
        <h2>Telegram conectado</h2>
        <p class="muted">
            @if ($destination)
                Seus lançamentos vão para o ambiente <strong>{{ $destination->name }}</strong>.
            @else
                Escolha para qual ambiente vão os seus lançamentos.
            @endif
        </p>
        <div class="actions">
            @if ($canCreate && $destination?->id !== $workspace->id)
                <button type="button" class="button secondary" wire:click="useWorkspace" wire:loading.attr="disabled">Usar este ambiente</button>
            @endif
            <button type="button" class="text-button danger" wire:click="disconnect" wire:loading.attr="disabled"
                data-confirm="O bot deixará de registrar lançamentos na sua conta. Os lançamentos já feitos serão preservados." data-confirm-title="Desconectar Telegram?" data-confirm-label="Desconectar" data-confirm-subject="Telegram">Desconectar</button>
        </div>
    @elseif ($url)
        <h2>Falta abrir o Telegram</h2>
        <p class="muted">Abra a conversa com o bot e toque em Iniciar. O link vale por {{ \App\Services\ConnectTelegram::EXPIRATION_MINUTES }} minutos e é só seu: não o compartilhe.</p>
        <a class="button" href="{{ $url }}" target="_blank" rel="noopener noreferrer">Abrir no Telegram ↗</a>
    @elseif ($canCreate)
        <h2>Registre sem abrir o Habittos</h2>
        <p class="muted">Envie “45,90 almoço” para o bot e o lançamento aparece neste ambiente.</p>
        <button type="button" class="button secondary" wire:click="connect" wire:loading.attr="disabled">Conectar Telegram</button>
    @else
        <h2>Conexão indisponível</h2>
        <p class="muted">Você precisa da permissão para criar lançamentos neste ambiente.</p>
    @endif
</div>
