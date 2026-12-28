<?php

namespace App\Services;

use App\Enums\EntryType;
use App\Enums\Permission;
use App\Enums\TelegramAction;
use App\Enums\TelegramDraft;
use App\Enums\TelegramEntryProblem;
use App\Models\Entry;
use App\Models\TelegramLink;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Processa uma atualização do Telegram. As respostas só são enviadas depois que os dados foram
 * confirmados no banco, e uma falha no envio não desfaz nem repete o lançamento.
 */
class HandleTelegramUpdate
{
    private const DRAFT_MINUTES = 60;

    private const RECENT_ENTRIES = 5;

    private const MAX_OPTIONS = 60;

    /** @var array<int, array{0: string, 1: array}> */
    private array $outbox = [];

    private int $chatId;

    private ?int $messageId = null;

    private int $updateId;

    private CarbonImmutable $today;

    public function __construct(
        private TelegramClient $client,
        private TelegramEntryParser $parser,
        private SuggestEntryCategory $categories,
        private SaveEntry $saveEntry,
        private DeleteEntry $deleteEntry,
        private ConnectTelegram $connections,
    ) {}

    public function handle(array $update): void
    {
        $callback = $update['callback_query'] ?? null;
        $message = $callback['message'] ?? $update['message'] ?? null;
        if (! isset($update['update_id']) || ($message['chat']['type'] ?? null) !== 'private') {
            return;
        }
        $this->outbox = [];
        $this->updateId = (int) $update['update_id'];
        $this->chatId = (int) $message['chat']['id'];
        $this->messageId = $callback ? (int) $message['message_id'] : null;
        $this->today = $callback
            ? CarbonImmutable::now()
            : CarbonImmutable::createFromTimestamp($message['date'] ?? time(), config('app.timezone'));

        try {
            DB::transaction(function () use ($callback, $message) {
                if (! DB::table('telegram_updates')->insertOrIgnore(['update_id' => $this->updateId, 'created_at' => now()])) {
                    return;
                }
                $callback ? $this->callback((string) ($callback['data'] ?? '')) : $this->message($message);
            });
        } catch (ValidationException $exception) {
            $this->fail($exception->validator->errors()->first());
        } catch (AuthorizationException) {
            $this->fail('Você não tem permissão para fazer isso neste ambiente.');
        } catch (ModelNotFoundException) {
            $this->fail('Esse registro não existe mais ou você perdeu o acesso a ele.');
        } catch (HttpExceptionInterface) {
            $this->fail('Essa ação não é permitida para este lançamento.');
        } catch (Throwable $exception) {
            report($exception);
            $this->fail('Algo deu errado e nada foi alterado. Tente de novo em instantes.');
        } finally {
            Auth::forgetUser();
        }

        if ($callback) {
            $this->deliver('answerCallbackQuery', ['callback_query_id' => $callback['id']]);
        }
        foreach ($this->outbox as [$method, $parameters]) {
            $this->deliver($method, $parameters);
        }
    }

    private function deliver(string $method, array $parameters): void
    {
        try {
            $this->client->call($method, $parameters);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** O banco foi desfeito: descarta as respostas preparadas e explica o motivo. */
    private function fail(string $reason): void
    {
        $this->outbox = [];
        $this->send('⚠️ '.e($reason));
    }

    private function send(string $html, array $keyboard = []): void
    {
        $this->outbox[] = ['sendMessage', $this->content($html, $keyboard)];
    }

    /** Atualiza a mensagem do botão tocado; sem botão, envia uma nova. */
    private function show(string $html, array $keyboard = []): void
    {
        if ($this->messageId === null) {
            $this->send($html, $keyboard);

            return;
        }
        $this->outbox[] = ['editMessageText', ['message_id' => $this->messageId, ...$this->content($html, $keyboard)]];
    }

    private function content(string $html, array $keyboard): array
    {
        return ['chat_id' => $this->chatId, 'text' => $html, 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => $keyboard]];
    }

    /** Carrega o vínculo da conversa e age em nome da pessoa conectada. */
    private function link(): ?TelegramLink
    {
        $link = TelegramLink::where('chat_id', $this->chatId)->lockForUpdate()->first();
        if ($link) {
            Auth::setUser($link->user);
        }

        return $link;
    }

    private function message(array $message): void
    {
        $text = trim((string) ($message['text'] ?? ''));
        [$command, $argument] = array_pad(preg_split('/\s+/', $text, 2), 2, '');
        $command = str_starts_with($command, '/') ? Str::lower(Str::before($command, '@')) : null;

        if ($command === '/start' && $argument !== '') {
            $this->connect($argument);

            return;
        }
        $link = $this->link();
        if (! $link) {
            $this->send("Esta conversa ainda não está conectada a uma conta.\n\nNo Habittos, abra <b>Configurações</b> e toque em <b>Conectar Telegram</b>.");

            return;
        }
        if ($command !== null) {
            $link->update(['draft' => null]);
            match ($command) {
                '/start', '/ajuda' => $this->send($this->help()),
                '/ambiente' => $this->chooseWorkspace($link),
                '/ultimos' => $this->recentEntries($link),
                '/desconectar' => $this->disconnect($link),
                default => $this->send('Não conheço esse comando. Veja os exemplos em /ajuda.'),
            };

            return;
        }
        if ($text === '') {
            $this->send('Por enquanto só entendo mensagens de texto. Veja os exemplos em /ajuda.');

            return;
        }
        $this->entryMessage($link, $text);
    }

    private function connect(string $code): void
    {
        $link = $this->connections->connect($code, $this->chatId);
        if (! $link) {
            $this->send('Esse link expirou ou já foi usado. Gere outro em <b>Configurações</b>, no Habittos.');

            return;
        }
        $destination = $link->destination();
        $this->send('✅ Conectado à conta de <b>'.e($link->user->name).'</b>.'
            .($destination ? "\nOs lançamentos vão para o ambiente <b>".e($destination->name).'</b>.' : '')
            ."\n\n".$this->help());
    }

    private function disconnect(TelegramLink $link): void
    {
        $link->delete();
        $this->send('Conta desconectada. Seus lançamentos continuam no Habittos.');
    }

    private function help(): string
    {
        return implode("\n", [
            'Escreva o valor e a descrição:',
            '<code>45,90 almoço</code>',
            '<code>mercado 230 ontem</code>',
            '<code>80 farmácia #saúde</code>',
            '<code>+3500 salário</code> registra uma receita',
            '<code>inv 200 reserva</code> registra um investimento',
            '<code>150 luz 10/01 pendente</code>',
            '',
            '/ultimos mostra os lançamentos recentes',
            '/ambiente troca o ambiente de destino',
            '/desconectar remove a conexão',
        ]);
    }

    private function chooseWorkspace(TelegramLink $link, string $intro = 'Para qual ambiente vão os próximos lançamentos?'): void
    {
        $rows = $link->user->workspaces()->orderBy('name')->get()
            ->filter(fn ($workspace) => $workspace->allows($link->user, Permission::FinanceCreate))
            ->take(self::MAX_OPTIONS)
            ->map(fn ($workspace) => [TelegramAction::SetWorkspace->button(($workspace->id === $link->workspace_id ? '✓ ' : '').$workspace->name, $workspace->id)])
            ->values()->all();
        $rows === []
            ? $this->show('Você não tem permissão para criar lançamentos em nenhum ambiente.')
            : $this->show($intro, $rows);
    }

    private function recentEntries(TelegramLink $link): void
    {
        $workspace = $link->destination();
        if (! $workspace) {
            $this->chooseWorkspace($link);

            return;
        }
        if (! $workspace->allows($link->user, Permission::FinanceView)) {
            throw new AuthorizationException;
        }
        $entries = $workspace->entries()->latest('id')->limit(self::RECENT_ENTRIES)->get();
        $entries->isEmpty()
            ? $this->send('Ainda não há lançamentos em <b>'.e($workspace->name).'</b>.')
            : $this->send('Últimos lançamentos em <b>'.e($workspace->name).'</b>. Toque em um para corrigir.', $entries->map(fn ($entry) => [
                TelegramAction::Show->button(Str::limit($entry->description, 30).' · '.Money::format($entry->amount_cents).' · '.$entry->date->format('d/m'), $entry->id),
            ])->all());
    }

    private function entryMessage(TelegramLink $link, string $text): void
    {
        $draft = $this->takeDraft($link);
        $kind = TelegramDraft::tryFrom($draft['kind'] ?? '');

        if ($kind === TelegramDraft::Date && ($date = $this->parser->onlyDate($text, $this->today))) {
            $this->updateEntry((int) $draft['entry_id'], ['date' => $date]);

            return;
        }
        $workspace = $link->destination();
        if (! $workspace) {
            $this->chooseWorkspace($link, 'O ambiente de destino não está mais disponível. Escolha outro e envie o lançamento de novo:');

            return;
        }
        if (! $workspace->allows($link->user, Permission::FinanceCreate)) {
            throw new AuthorizationException;
        }

        $entry = $this->parser->parse($text, $this->today);
        $onlyAmount = $entry->amount !== null && $entry->description === '';
        $onlyDescription = $entry->problem === TelegramEntryProblem::MissingAmount && $entry->description !== '';
        if (($kind === TelegramDraft::Amount && $onlyAmount) || ($kind === TelegramDraft::Description && $onlyDescription)) {
            $text = $draft['text'].' '.$text;
            $entry = $this->parser->parse($text, $this->today);
        }
        if ($entry->problem) {
            $this->askAboutProblem($link, $entry, $text);

            return;
        }

        $category = $entry->category !== null
            ? $this->categories->named($workspace, $entry->type, $entry->category)
            : $this->categories->forDescription($workspace, $entry->type, $entry->description);
        $description = $entry->description !== '' ? $entry->description : ($category?->name ?? '');
        if ($description === '') {
            $this->putDraft($link, TelegramDraft::Description, ['text' => $text]);
            $this->send('O que foi esse lançamento de <b>'.Money::format(Money::cents($entry->amount)).'</b>?');

            return;
        }

        $data = [
            'description' => $description,
            'type' => $entry->type->value,
            'amount' => $entry->amount,
            'date' => $entry->date,
            'category_id' => $category?->id,
            'paid' => $entry->paid,
        ];
        $data = validator($data, EntryRules::forWorkspace($workspace->id, $data['type']), attributes: ['amount' => 'valor', 'description' => 'descrição', 'date' => 'data'])->validate();
        $unknownCategory = $entry->category !== null && ! $category ? $entry->category : null;

        if ($this->looksLikeCreditCard($workspace, $entry)) {
            $this->askConfirmation($link, $workspace, $data, 'Parece uma compra no cartão. Registre em <b>Cartões de crédito</b>, no Habittos, para não contar de novo quando a fatura for paga.', 'Registrar como despesa comum');

            return;
        }
        // Sem poder excluir, a pessoa não conseguiria desfazer; por isso confere antes de gravar.
        if (! $workspace->allows($link->user, Permission::FinanceDelete)) {
            $this->askConfirmation($link, $workspace, $data, 'Confira antes de registrar:', 'Registrar', $unknownCategory);

            return;
        }
        $this->createEntry($workspace, $data, $unknownCategory);
    }

    private function askAboutProblem(TelegramLink $link, TelegramEntry $entry, string $text): void
    {
        if ($entry->problem === TelegramEntryProblem::MissingAmount && $entry->description !== '') {
            $this->putDraft($link, TelegramDraft::Amount, ['text' => $text]);
            $this->send('Qual foi o valor de <b>'.e(Str::limit($entry->description, 180)).'</b>?');

            return;
        }
        $this->send(match ($entry->problem) {
            TelegramEntryProblem::MissingAmount => 'Não encontrei o valor. Escreva, por exemplo, <code>45,90 almoço</code>.',
            TelegramEntryProblem::InvalidAmount => 'Não entendi o valor. Escreva por extenso em números, como <code>1.234,56</code> ou <code>2000</code>.',
            TelegramEntryProblem::ManyAmounts => 'Encontrei mais de um número. Marque o valor com R$, por exemplo <code>2 pizzas R$80</code>.',
            TelegramEntryProblem::InvalidDate => 'Essa data não existe. Use dia e mês, como <code>10/01</code>.',
            TelegramEntryProblem::ManyDates => 'Encontrei mais de uma data. Envie um lançamento por mensagem.',
        });
    }

    private function looksLikeCreditCard(Workspace $workspace, TelegramEntry $entry): bool
    {
        if ($entry->type !== EntryType::Expense) {
            return false;
        }
        $plain = fn (string $value) => ' '.trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($value)))).' ';
        $description = $plain($entry->description);

        return $entry->looksLikeCreditCard || $workspace->creditCards()->pluck('name')
            ->contains(fn ($name) => trim($plain($name)) !== '' && str_contains($description, $plain($name)));
    }

    private function askConfirmation(TelegramLink $link, Workspace $workspace, array $data, string $intro, string $label, ?string $unknownCategory = null): void
    {
        $this->putDraft($link, TelegramDraft::Confirmation, ['key' => $this->updateId, 'workspace_id' => $workspace->id, 'data' => $data]);
        $preview = (new Entry)->forceFill([...collect($data)->except('amount')->all(), 'amount_cents' => Money::cents($data['amount'])]);
        $this->send($intro."\n\n".$this->details($preview).$this->categoryWarning($unknownCategory), [[
            TelegramAction::Confirm->button($label, $this->updateId),
            TelegramAction::Cancel->button('Cancelar', $this->updateId),
        ]]);
    }

    private function createEntry(Workspace $workspace, array $data, ?string $unknownCategory = null): void
    {
        $data['amount_cents'] = Money::cents($data['amount']);
        unset($data['amount']);
        $entry = $this->saveEntry->handle($workspace, $data)->refresh();
        $title = '✅ '.EntryType::from($entry->type)->label().' em <b>'.e($workspace->name).'</b>';
        $this->show($title."\n".$this->details($entry).$this->categoryWarning($unknownCategory), $this->entryKeyboard($workspace, $entry, offerCategories: true));
    }

    private function categoryWarning(?string $name): string
    {
        return $name === null ? '' : "\n\nNão encontrei uma única categoria para “".e($name).'”.';
    }

    private function details(Entry $entry): string
    {
        $date = match ($entry->date->toDateString()) {
            $this->today->toDateString() => 'Hoje',
            $this->today->subDay()->toDateString() => 'Ontem',
            default => $entry->date->format('d/m/Y'),
        };
        $settled = $entry->type === EntryType::Income->value ? 'Recebida' : ($entry->type === EntryType::Expense->value ? 'Paga' : 'Efetivado');

        return '<b>'.e($entry->description).'</b> · '.Money::format($entry->amount_cents)."\n"
            .implode(' · ', [$date, e($entry->category?->name ?? 'Sem categoria'), $entry->paid ? $settled : 'Pendente']);
    }

    /** Mostra só as ações que a pessoa pode executar no ambiente. */
    private function entryKeyboard(Workspace $workspace, Entry $entry, bool $offerCategories = false): array
    {
        $rows = [];
        if ($workspace->allows(Auth::user(), Permission::FinanceUpdate)) {
            if ($offerCategories && $entry->category_id === null) {
                $rows = $this->categoryRows($workspace, $entry);
            }
            $rows[] = [
                ...($rows === [] ? [TelegramAction::ChooseCategory->button('Categoria', $entry->id)] : []),
                TelegramAction::ChooseDate->button('Data', $entry->id),
                $entry->paid ? TelegramAction::SetPaid->button('Marcar pendente', $entry->id, 0) : TelegramAction::SetPaid->button('Marcar efetivado', $entry->id, 1),
            ];
        }
        if ($workspace->allows(Auth::user(), Permission::FinanceDelete)) {
            $rows[] = [TelegramAction::Delete->button('Desfazer', $entry->id)];
        }

        return $rows;
    }

    private function categoryRows(Workspace $workspace, Entry $entry): array
    {
        return $workspace->categories()->where('type', $entry->type)->orderBy('name')->limit(self::MAX_OPTIONS)->get()
            ->map(fn ($category) => TelegramAction::SetCategory->button($category->name, $entry->id, $category->id))
            ->chunk(3)->map(fn ($row) => $row->values()->all())->values()->all();
    }

    private function callback(string $data): void
    {
        $arguments = explode(':', $data);
        $action = TelegramAction::tryFrom(array_shift($arguments));
        [$id, $value] = array_pad(array_map('intval', $arguments), 2, 0);
        $link = $this->link();
        if (! $link) {
            $this->show('Esta conversa não está mais conectada. Conecte de novo em <b>Configurações</b>, no Habittos.');

            return;
        }

        match ($action) {
            TelegramAction::Show => $this->showEntry($id),
            TelegramAction::ChooseCategory => $this->chooseCategory($id),
            TelegramAction::SetCategory => $this->setCategory($id, $value),
            TelegramAction::ChooseDate => $this->chooseDate($id),
            TelegramAction::SetDate => $this->updateEntry($id, ['date' => $this->today->subDays(max(0, min(2, $value)))->toDateString()]),
            TelegramAction::AskDate => $this->askDate($link, $id),
            TelegramAction::SetPaid => $this->updateEntry($id, ['paid' => $value === 1]),
            TelegramAction::Delete => $this->deleteEntry($id),
            TelegramAction::Confirm => $this->confirm($link, $id),
            TelegramAction::Cancel => $this->cancel($link, $id),
            TelegramAction::SetWorkspace => $this->setWorkspace($link, $id),
            null => null,
        };
    }

    /** O botão pode ser de outro ambiente que não o atual, mas nunca de um que a pessoa não acesse. */
    private function find(int $entryId): array
    {
        $workspace = Auth::user()->workspaces()->whereHas('entries', fn ($query) => $query->whereKey($entryId))->firstOrFail();

        return [$workspace, $workspace->entries()->with('category')->findOrFail($entryId)];
    }

    private function editable(int $entryId): array
    {
        [$workspace, $entry] = $this->find($entryId);
        if (! $workspace->allows(Auth::user(), Permission::FinanceUpdate)) {
            throw new AuthorizationException;
        }

        return [$workspace, $entry];
    }

    private function renderEntry(Workspace $workspace, Entry $entry): void
    {
        $this->show(EntryType::from($entry->type)->label().' em <b>'.e($workspace->name)."</b>\n".$this->details($entry), $this->entryKeyboard($workspace, $entry));
    }

    private function showEntry(int $entryId): void
    {
        [$workspace, $entry] = $this->find($entryId);
        if (! $workspace->allows(Auth::user(), Permission::FinanceView) && ! $workspace->allows(Auth::user(), Permission::FinanceUpdate)) {
            throw new AuthorizationException;
        }
        $this->renderEntry($workspace, $entry);
    }

    private function updateEntry(int $entryId, array $data): void
    {
        [$workspace] = $this->editable($entryId);
        $this->renderEntry($workspace, $this->saveEntry->handle($workspace, $data, $entryId)->refresh());
    }

    private function chooseCategory(int $entryId): void
    {
        [$workspace, $entry] = $this->editable($entryId);
        $this->show($this->details($entry)."\n\nEscolha a categoria:", [
            ...$this->categoryRows($workspace, $entry),
            [TelegramAction::SetCategory->button('Sem categoria', $entryId, 0), TelegramAction::Show->button('Voltar', $entryId)],
        ]);
    }

    private function setCategory(int $entryId, int $categoryId): void
    {
        [$workspace, $entry] = $this->editable($entryId);
        $category = $categoryId ? $workspace->categories()->where('type', $entry->type)->findOrFail($categoryId) : null;
        $this->updateEntry($entryId, ['category_id' => $category?->id]);
    }

    private function chooseDate(int $entryId): void
    {
        [, $entry] = $this->editable($entryId);
        $this->show($this->details($entry)."\n\nEscolha a data:", [
            [
                TelegramAction::SetDate->button('Hoje', $entryId, 0),
                TelegramAction::SetDate->button('Ontem', $entryId, 1),
                TelegramAction::SetDate->button('Anteontem', $entryId, 2),
            ],
            [TelegramAction::AskDate->button('Outra data', $entryId), TelegramAction::Show->button('Voltar', $entryId)],
        ]);
    }

    private function askDate(TelegramLink $link, int $entryId): void
    {
        [, $entry] = $this->editable($entryId);
        $this->putDraft($link, TelegramDraft::Date, ['entry_id' => $entryId]);
        $this->show($this->details($entry)."\n\nEnvie a nova data, como <code>10/01</code>.", [[TelegramAction::Show->button('Voltar', $entryId)]]);
    }

    private function deleteEntry(int $entryId): void
    {
        [$workspace, $entry] = $this->find($entryId);
        $this->deleteEntry->handle($workspace, $entryId);
        $this->show('🗑 Lançamento desfeito: '.e($entry->description).' · '.Money::format($entry->amount_cents));
    }

    private function confirm(TelegramLink $link, int $key): void
    {
        $draft = $this->takeDraft($link);
        if (($draft['kind'] ?? null) !== TelegramDraft::Confirmation->value || $draft['key'] !== $key) {
            $this->show('Essa confirmação não vale mais. Envie o lançamento de novo.');

            return;
        }
        $workspace = $link->user->workspaces()->findOrFail($draft['workspace_id']);
        $data = validator($draft['data'], EntryRules::forWorkspace($workspace->id, $draft['data']['type']))->validate();
        $this->createEntry($workspace, $data);
    }

    private function cancel(TelegramLink $link, int $key): void
    {
        if (($link->draft['key'] ?? null) === $key) {
            $link->update(['draft' => null]);
        }
        $this->show('Cancelado. Nada foi registrado.');
    }

    private function setWorkspace(TelegramLink $link, int $workspaceId): void
    {
        $workspace = $link->user->workspaces()->findOrFail($workspaceId);
        if (! $workspace->allows($link->user, Permission::FinanceCreate)) {
            throw new AuthorizationException;
        }
        $link->update(['workspace_id' => $workspace->id]);
        $this->show('Os próximos lançamentos vão para <b>'.e($workspace->name).'</b>.');
    }

    private function putDraft(TelegramLink $link, TelegramDraft $kind, array $data): void
    {
        $link->update(['draft' => ['kind' => $kind->value, 'expires_at' => now()->addMinutes(self::DRAFT_MINUTES)->timestamp, ...$data]]);
    }

    /** O rascunho vale para uma única mensagem ou toque. */
    private function takeDraft(TelegramLink $link): array
    {
        $draft = $link->draft ?? [];
        if ($draft !== []) {
            $link->update(['draft' => null]);
        }

        return ($draft['expires_at'] ?? 0) >= now()->timestamp ? $draft : [];
    }
}
