<?php

namespace Tests\Feature;

use App\Enums\EntryType;
use App\Livewire\TelegramConnection;
use App\Models\Entry;
use App\Models\TelegramLink;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CreateWorkspace;
use App\Services\SuggestEntryCategory;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class TelegramTest extends TestCase
{
    use RefreshDatabase;

    private const CHAT = 5000000001;

    private int $updateId = 100;

    private User $user;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram' => ['token' => 'token-secreto', 'username' => 'habittos_bot', 'webhook_secret' => 'segredo-do-webhook']]);
        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);
        $this->travelTo('2026-12-27 12:00:00');
        $this->user = User::factory()->create(['name' => 'Ana']);
        $this->workspace = app(CreateWorkspace::class)->handle($this->user, 'Casa');
    }

    private function connect(?User $user = null, ?Workspace $workspace = null): TelegramLink
    {
        return TelegramLink::create(['user_id' => ($user ?? $this->user)->id, 'workspace_id' => ($workspace ?? $this->workspace)->id, 'chat_id' => self::CHAT]);
    }

    private function member(array $permissions): User
    {
        $member = User::factory()->create();
        $this->workspace->members()->attach($member, ['permissions' => $permissions]);

        return $member;
    }

    private function postUpdate(array $update, string $secret = 'segredo-do-webhook')
    {
        return $this->postJson('/telegram/webhook', $update, ['X-Telegram-Bot-Api-Secret-Token' => $secret]);
    }

    private function say(string $text, array $chat = []): void
    {
        $this->postUpdate(['update_id' => ++$this->updateId, 'message' => [
            'message_id' => 1, 'date' => now()->timestamp, 'chat' => ['id' => self::CHAT, 'type' => 'private', ...$chat], 'text' => $text,
        ]])->assertNoContent();
    }

    private function tap(string $data): void
    {
        $this->postUpdate(['update_id' => ++$this->updateId, 'callback_query' => [
            'id' => 'callback', 'data' => $data, 'message' => ['message_id' => 77, 'date' => 0, 'chat' => ['id' => self::CHAT, 'type' => 'private']],
        ]])->assertNoContent();
    }

    private function lastReply(): array
    {
        [$request] = Http::recorded()->last();

        return ['method' => Str::afterLast($request->url(), '/'), ...$request->data()];
    }

    private function buttons(): array
    {
        return collect($this->lastReply()['reply_markup']['inline_keyboard'])->flatten(1)->pluck('callback_data', 'text')->all();
    }

    private function category(string $name, EntryType $type = EntryType::Expense): int
    {
        return $this->workspace->categories()->where(['name' => $name, 'type' => $type->value])->firstOrFail()->id;
    }

    public function test_webhook_requires_the_secret(): void
    {
        $this->connect();
        $update = ['update_id' => 1, 'message' => ['message_id' => 1, 'date' => time(), 'chat' => ['id' => self::CHAT, 'type' => 'private'], 'text' => '10 pão']];

        $this->postUpdate($update, 'errado')->assertForbidden();
        config(['services.telegram.webhook_secret' => null]);
        $this->postUpdate($update, '')->assertForbidden();

        $this->assertDatabaseCount('entries', 0);
        Http::assertNothingSent();
    }

    public function test_connects_with_a_single_use_link(): void
    {
        $this->actingAs($this->user);
        $component = Livewire::test(TelegramConnection::class, ['workspaceId' => $this->workspace->id])->call('connect')->assertSee('Abrir no Telegram');
        $code = Str::after($component->get('url'), '?start=');
        $this->assertStringStartsWith('https://t.me/habittos_bot?start=', $component->get('url'));

        $this->say('/start '.$code);
        $this->assertStringContainsString('Ana', $this->lastReply()['text']);
        $this->assertDatabaseHas('telegram_links', ['user_id' => $this->user->id, 'chat_id' => self::CHAT, 'workspace_id' => $this->workspace->id]);
        $this->actingAs($this->user);
        $component->call('$refresh')->assertSee('Telegram conectado')->assertSee('Casa');

        $this->say('/start '.$code);
        $this->assertStringContainsString('já foi usado', $this->lastReply()['text']);

        $this->actingAs($this->user);
        $component->call('disconnect')->assertSee('Conectar Telegram');
        $this->assertDatabaseCount('telegram_links', 0);
    }

    public function test_expired_link_and_unconnected_chat_cannot_register(): void
    {
        $this->actingAs($this->user);
        $url = Livewire::test(TelegramConnection::class, ['workspaceId' => $this->workspace->id])->call('connect')->get('url');
        $this->travel(11)->minutes();

        $this->say('/start '.Str::after($url, '?start='));
        $this->say('45,90 almoço');

        $this->assertStringContainsString('não está conectada', $this->lastReply()['text']);
        $this->assertDatabaseCount('telegram_links', 0);
        $this->assertDatabaseCount('entries', 0);
    }

    public function test_registers_an_entry_with_the_same_defaults_as_the_form(): void
    {
        $this->connect();
        $this->say('45,90 almoço <b>');

        $entry = $this->workspace->entries()->sole();
        $this->assertSame(['Almoço <b>', 'expense', 4590, '2026-12-27', true, false, false, true, null], [
            $entry->description, $entry->type, $entry->amount_cents, $entry->date->toDateString(), $entry->paid,
            $entry->is_fixed, $entry->is_installment, $entry->counts_toward_weekly_spending, $entry->category_id,
        ]);
        $reply = $this->lastReply();
        $this->assertSame('sendMessage', $reply['method']);
        $this->assertStringContainsString('Almoço &lt;b&gt;', $reply['text']);
        $this->assertStringContainsString('R$ 45,90', $reply['text']);
        $this->assertArrayHasKey('Alimentação', $this->buttons());
        $this->assertArrayHasKey('Desfazer', $this->buttons());
    }

    public function test_repeated_delivery_registers_once(): void
    {
        $this->connect();
        $this->say('10 pão');
        $this->updateId--;
        $this->say('10 pão');

        $this->assertDatabaseCount('entries', 1);
        Http::assertSentCount(1);
    }

    public function test_reply_failure_keeps_the_entry_and_does_not_leak_the_token(): void
    {
        $this->connect();
        Http::swap(new Factory);
        Http::fake(fn () => throw new ConnectionException('cURL error for https://api.telegram.org/bottoken-secreto/sendMessage'));
        $reported = [];
        $this->app->make(ExceptionHandler::class)->reportable(function (\Throwable $e) use (&$reported) {
            $reported[] = (string) $e;

            return false;
        });

        $this->say('10 pão');

        $this->assertDatabaseCount('entries', 1);
        $this->assertCount(1, $reported);
        $this->assertStringNotContainsString('token-secreto', $reported[0]);
    }

    public function test_ignores_groups_and_explains_unsupported_content(): void
    {
        $this->connect();
        $this->say('10 pão', ['type' => 'group']);
        Http::assertNothingSent();

        $this->say('');
        $this->assertStringContainsString('só entendo mensagens de texto', $this->lastReply()['text']);
        $this->assertDatabaseCount('entries', 0);
    }

    public function test_asks_for_the_missing_part_and_completes_the_entry(): void
    {
        $this->connect();
        $this->say('almoço ontem');
        $this->assertStringContainsString('Qual foi o valor', $this->lastReply()['text']);
        $this->say('45,90');
        $this->say('32');
        $this->assertStringContainsString('O que foi', $this->lastReply()['text']);
        $this->say('café');

        $this->assertSame([['Almoço', 4590, '2026-12-26'], ['Café', 3200, '2026-12-27']], $this->workspace->entries()->orderBy('id')->get()
            ->map(fn ($entry) => [$entry->description, $entry->amount_cents, $entry->date->toDateString()])->all());
    }

    public function test_an_unrelated_message_discards_the_question(): void
    {
        $this->connect();
        $this->say('almoço');
        $this->say('20 café');
        $this->say('45,90');

        $this->assertSame(['Café'], $this->workspace->entries()->pluck('description')->all());
        $this->assertStringContainsString('O que foi', $this->lastReply()['text']);
    }

    public function test_buttons_correct_and_undo_the_entry(): void
    {
        $this->connect();
        $this->say('45,90 almoço');
        $id = $this->workspace->entries()->sole()->id;

        $this->tap($this->buttons()['Alimentação']);
        $this->assertSame('editMessageText', $this->lastReply()['method']);
        $this->assertSame(77, $this->lastReply()['message_id']);
        $this->tap($this->buttons()['Marcar pendente']);
        $this->tap($this->buttons()['Data']);
        $this->tap($this->buttons()['Ontem']);
        $entry = Entry::find($id);
        $this->assertSame([$this->category('Alimentação'), false, '2026-12-26', 4590], [$entry->category_id, $entry->paid, $entry->date->toDateString(), $entry->amount_cents]);

        $this->tap($this->buttons()['Data']);
        $this->tap($this->buttons()['Outra data']);
        $this->say('10/01');
        $this->assertSame('2027-01-10', Entry::find($id)->date->toDateString());

        $this->tap($this->buttons()['Desfazer']);
        $this->assertDatabaseCount('entries', 0);
        $this->tap("paid:$id:1");
        $this->assertStringContainsString('não existe mais', $this->lastReply()['text']);
    }

    public function test_buttons_never_reach_other_peoples_data(): void
    {
        $this->connect();
        $other = app(CreateWorkspace::class)->handle(User::factory()->create(), 'Outro');
        $foreign = $other->entries()->create(['description' => 'Segredo', 'type' => 'expense', 'amount_cents' => 100, 'date' => '2026-12-01', 'paid' => true]);
        $own = $this->workspace->entries()->create(['description' => 'Meu', 'type' => 'expense', 'amount_cents' => 100, 'date' => '2026-12-01']);

        foreach (["show:{$foreign->id}", "paid:{$foreign->id}:0", "del:{$foreign->id}", "ws:{$other->id}", "cat:{$own->id}:{$other->categories()->first()->id}", 'cat:'.$own->id.':'.$this->category('Salário', EntryType::Income), 'inexistente:1'] as $data) {
            $this->tap($data);
            $this->assertStringNotContainsString('Segredo', json_encode($this->lastReply()));
        }

        $this->assertTrue($foreign->fresh()->paid);
        $this->assertNull($own->fresh()->category_id);
        $this->assertSame($this->workspace->id, TelegramLink::sole()->workspace_id);
    }

    public function test_member_without_delete_permission_confirms_first(): void
    {
        $this->connect($this->member(['finance.create']));
        $this->say('45,90 almoço');
        $this->assertDatabaseCount('entries', 0);
        $confirm = $this->buttons()['Registrar'];

        $this->tap($confirm);
        $this->assertDatabaseCount('entries', 1);
        $this->assertSame([], $this->buttons());
        $this->tap($confirm);
        $this->assertDatabaseCount('entries', 1);
        $this->assertStringContainsString('não vale mais', $this->lastReply()['text']);

        $id = Entry::sole()->id;
        foreach (["del:$id", "paid:$id:0", "show:$id", "cats:$id"] as $data) {
            $this->tap($data);
            $this->assertStringContainsString('não tem permissão', $this->lastReply()['text']);
        }
        $this->say('/ultimos');
        $this->assertStringContainsString('não tem permissão', $this->lastReply()['text']);
        $this->assertTrue(Entry::sole()->paid);
    }

    public function test_access_is_checked_on_every_message(): void
    {
        $member = $this->member(['finance.create', 'finance.delete']);
        $this->connect($member);
        $this->workspace->members()->updateExistingPivot($member->id, ['permissions' => ['finance.view']]);
        $this->say('10 pão');
        $this->assertStringContainsString('não tem permissão', $this->lastReply()['text']);

        $this->workspace->members()->detach($member);
        $this->say('10 pão');
        $this->assertDatabaseCount('entries', 0);
    }

    public function test_card_purchases_are_not_registered_without_confirmation(): void
    {
        $this->connect();
        $this->workspace->creditCards()->create(['name' => 'Nubank', 'limit_cents' => 100000, 'closing_day' => 1, 'due_day' => 10]);
        foreach (['tênis 300 3x', 'mercado 50 nubank'] as $text) {
            $this->say($text);
            $this->assertStringContainsString('compra no cartão', $this->lastReply()['text']);
        }
        $this->assertDatabaseCount('entries', 0);

        $this->tap($this->buttons()['Registrar como despesa comum']);
        $this->assertSame('Mercado nubank', $this->workspace->entries()->sole()->description);

        $this->say('tênis 300 3x');
        $this->tap($this->buttons()['Cancelar']);
        $this->assertDatabaseCount('entries', 1);
    }

    public function test_switches_workspace_and_lists_recent_entries(): void
    {
        $this->connect();
        $trip = app(CreateWorkspace::class)->handle($this->user, 'Viagem');
        $this->say('10 pão');
        $this->say('/ambiente');
        $this->tap($this->buttons()['Viagem']);
        $this->say('200 hotel');
        $this->assertSame(['Hotel'], $trip->entries()->pluck('description')->all());

        $this->say('/ultimos');
        $buttons = $this->buttons();
        $this->assertCount(1, $buttons);
        $this->assertStringContainsString('Hotel', array_key_first($buttons));

        $trip->delete();
        $this->say('10 pão');
        $this->assertSame(['✓ Casa'], str_replace('Casa', '✓ Casa', array_keys($this->buttons())));
        $this->assertDatabaseCount('entries', 1);

        $this->say('/desconectar');
        $this->assertDatabaseCount('telegram_links', 0);
    }

    public function test_uses_the_informed_category_and_warns_when_it_is_unknown(): void
    {
        $this->connect();
        $this->say('80 farmácia #saude');
        $this->say('25 lanche #ali');
        $this->say('30 #lazer');
        $this->say('+90 devolução #reembolsos');
        $this->say('40 presente #xyz');
        $this->assertStringContainsString('xyz', $this->lastReply()['text']);

        $this->assertSame([
            ['Farmácia', 'Saúde'], ['Lanche', 'Alimentação'], ['Lazer', 'Lazer'], ['Devolução', 'Reembolsos'], ['Presente', null],
        ], $this->workspace->entries()->with('category')->orderBy('id')->get()->map(fn ($entry) => [$entry->description, $entry->category?->name])->all());
    }

    public function test_learns_categories_from_history_and_corrections(): void
    {
        $this->connect();
        $suggest = fn (string $text) => app(SuggestEntryCategory::class)->forDescription($this->workspace, EntryType::Expense, $text)?->name;
        $this->assertNull($suggest('Uber'));
        $this->assertSame('Transporte', $suggest('Transporte escolar'));
        $this->assertNull($suggest('Sushi'));

        $this->say('35 uber');
        $this->tap($this->buttons()['Transporte']);
        $this->assertSame('Transporte', $suggest('ÚBER'));
        $this->assertSame('Transporte', $suggest('Uber centro'));
        $this->assertNull($suggest('Cartório centro'));

        $this->travel(1)->minutes();
        $this->say('35 uber');
        $this->travel(1)->minutes();
        $this->tap('cat:'.Entry::min('id').':'.$this->category('Lazer'));
        $this->assertSame('Lazer', $suggest('Uber'));
        $this->assertNull($suggest('Uber centro'));

        $this->say('20 transporte escolar');
        $this->tap('cat:'.Entry::max('id').':'.$this->category('Família'));
        $this->assertSame('Família', $suggest('Transporte escolar'));
    }

    public function test_rejects_values_outside_the_limits(): void
    {
        $this->connect();
        foreach (['0 almoço', '9999999999 almoço', '10 '.str_repeat('a', 181)] as $text) {
            $this->say($text);
            $this->assertStringContainsString('⚠️', $this->lastReply()['text']);
        }
        $this->assertDatabaseCount('entries', 0);
    }

    public function test_settings_show_the_integration_only_when_configured(): void
    {
        $this->actingAs($this->user)->get(route('settings.index', $this->workspace))->assertOk()->assertSee('Conectar Telegram');
        config(['services.telegram.token' => null]);
        $this->get(route('settings.index', $this->workspace))->assertOk()->assertDontSee('Telegram');

        config(['services.telegram.token' => 'x']);
        $member = $this->member(['finance.view']);
        $this->actingAs($member);
        Livewire::test(TelegramConnection::class, ['workspaceId' => $this->workspace->id])->assertDontSee('Conectar Telegram')->call('connect')->assertForbidden();
    }

    public function test_webhook_command_requires_https_and_a_secret(): void
    {
        config(['app.url' => 'http://localhost']);
        $this->artisan('telegram:webhook')->assertFailed();
        Http::assertNothingSent();

        url()->forceRootUrl('https://habittos.test');
        url()->forceScheme('https');
        $this->artisan('telegram:webhook')->assertSuccessful();
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/setWebhook')
            && $request['url'] === 'https://habittos.test/telegram/webhook' && $request['secret_token'] === 'segredo-do-webhook');
    }
}
