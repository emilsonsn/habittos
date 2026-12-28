<?php

namespace App\Livewire;

use App\Enums\Permission;
use App\Models\TelegramLink;
use App\Models\Workspace;
use App\Services\ConnectTelegram;
use App\Services\TelegramClient;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class TelegramConnection extends Component
{
    #[Locked]
    public int $workspaceId;

    #[Locked]
    public ?string $url = null;

    public function mount(int $workspaceId): void
    {
        $this->workspaceId = $workspaceId;
        $this->workspace();
    }

    private function workspace(): Workspace
    {
        abort_unless(auth()->check(), 401);

        return auth()->user()->workspaces()->findOrFail($this->workspaceId);
    }

    private function link(): ?TelegramLink
    {
        return TelegramLink::where('user_id', auth()->id())->first();
    }

    public function connect(): void
    {
        $workspace = $this->workspace();
        abort_unless(TelegramClient::configured(), 404);
        Gate::authorize(Permission::FinanceCreate->value, $workspace);
        $this->url = app(ConnectTelegram::class)->url(auth()->user(), $workspace);
    }

    public function useWorkspace(): void
    {
        $workspace = $this->workspace();
        Gate::authorize(Permission::FinanceCreate->value, $workspace);
        $this->link()?->update(['workspace_id' => $workspace->id]);
    }

    public function disconnect(): void
    {
        $this->workspace();
        $this->link()?->delete();
        $this->url = null;
    }

    public function render()
    {
        $workspace = $this->workspace();
        $link = $this->link();
        if ($link) {
            $this->url = null;
        }

        return view('livewire.telegram-connection', [
            'workspace' => $workspace,
            'link' => $link,
            'destination' => $link?->destination(),
            'canCreate' => $workspace->allows(auth()->user(), Permission::FinanceCreate),
        ]);
    }
}
