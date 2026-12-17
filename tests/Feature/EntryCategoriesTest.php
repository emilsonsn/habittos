<?php

namespace Tests\Feature;

use App\Livewire\CategoryManager;
use App\Livewire\EntryForm;
use App\Livewire\FinanceDashboard;
use App\Models\User;
use App\Services\CreateWorkspace;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EntryCategoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_workspaces_get_default_categories_for_each_entry_type(): void
    {
        $workspace = app(CreateWorkspace::class)->handle(User::factory()->create(), 'Casa');

        $this->assertSame(8, $workspace->categories()->where('type', 'expense')->count());
        $this->assertSame(['Outros', 'Reembolsos', 'Renda extra', 'Salário'], $workspace->categories()->where('type', 'income')->orderBy('name')->pluck('name')->all());
        $this->assertSame(5, $workspace->categories()->where('type', 'investment')->count());
    }

    public function test_entry_form_lists_only_categories_of_the_selected_type_and_clears_selection_when_type_changes(): void
    {
        $user = User::factory()->create();
        $workspace = app(CreateWorkspace::class)->handle($user, 'Casa');
        $this->actingAs($user);
        $expense = $workspace->categories()->where('type', 'expense')->where('name', 'Moradia')->firstOrFail();

        Livewire::test(EntryForm::class, ['workspaceId' => $workspace->id])
            ->assertSee('Moradia')->assertDontSee('Previdência')->assertSee('Gerenciar categorias')
            ->set('form.category_id', $expense->id)
            ->set('form.type', 'investment')
            ->assertSet('form.category_id', null)
            ->assertSee('Previdência')->assertDontSee('Moradia');
    }

    public function test_entry_rejects_category_from_another_type(): void
    {
        $user = User::factory()->create();
        $workspace = app(CreateWorkspace::class)->handle($user, 'Casa');
        $this->actingAs($user);
        $expense = $workspace->categories()->where('type', 'expense')->firstOrFail();

        $this->post(route('entries.store', $workspace), ['description' => 'Salário', 'type' => 'income', 'amount' => '100.00', 'date' => '2026-10-01', 'category_id' => $expense->id])
            ->assertSessionHasErrors('category_id');
        $this->assertDatabaseCount('entries', 0);
    }

    public function test_manager_creates_renames_and_deletes_categories_per_type(): void
    {
        $user = User::factory()->create();
        $workspace = app(CreateWorkspace::class)->handle($user, 'Casa');
        $this->actingAs($user);

        $manager = Livewire::test(CategoryManager::class, ['workspaceId' => $workspace->id])
            ->call('openManager', $workspace->id, 'income')
            ->assertSet('open', true)->assertSet('type', 'income')
            ->assertSee('Salário')->assertDontSee('Moradia')
            ->set('newName', '  Moradia  ')->call('create')->assertHasNoErrors()
            ->assertDispatched('categories-changed');
        $created = $workspace->categories()->where(['type' => 'income', 'name' => 'Moradia'])->firstOrFail();
        $this->assertTrue($workspace->categories()->where(['type' => 'expense', 'name' => 'Moradia'])->exists());

        $manager->set('newName', 'Salário')->call('create')->assertHasErrors('newName');

        $manager->call('startEditing', $created->id)->set('editingName', 'Aluguel recebido')->call('saveEditing')->assertHasNoErrors();
        $this->assertSame('Aluguel recebido', $created->fresh()->name);
        $this->assertSame('income', $created->fresh()->type);

        $entry = $workspace->entries()->create(['description' => 'Aluguel', 'type' => 'income', 'amount_cents' => 1000, 'date' => '2026-10-01', 'category_id' => $created->id]);
        $manager->call('$refresh')->assertSee('1 lançamento')->call('delete', $created->id)
            ->assertDispatched('categories-changed', workspaceId: $workspace->id, type: 'income', deletedId: $created->id);
        $this->assertModelMissing($created);
        $this->assertNull($entry->fresh()->category_id);
        $this->assertModelExists($entry);
    }

    public function test_manager_cannot_touch_categories_of_another_type_or_workspace(): void
    {
        $user = User::factory()->create();
        $workspace = app(CreateWorkspace::class)->handle($user, 'Casa');
        $other = app(CreateWorkspace::class)->handle(User::factory()->create(), 'Outro');
        $this->actingAs($user);
        $expense = $workspace->categories()->where('type', 'expense')->firstOrFail();
        $foreign = $other->categories()->where('type', 'income')->firstOrFail();

        $manager = Livewire::test(CategoryManager::class, ['workspaceId' => $workspace->id])->call('openManager', $workspace->id, 'income');
        foreach ([$expense->id, $foreign->id] as $id) {
            try {
                $manager->call('delete', $id);
                $this->fail('A categoria fora do tipo ou do ambiente não deveria ser encontrada.');
            } catch (ModelNotFoundException) {
            }
        }
        $this->assertModelExists($expense);
        $this->assertModelExists($foreign);
    }

    public function test_managing_categories_requires_budget_permission(): void
    {
        $owner = User::factory()->create();
        $workspace = app(CreateWorkspace::class)->handle($owner, 'Casa');
        $member = User::factory()->create();
        $workspace->members()->attach($member, ['permissions' => ['finance.view', 'finance.create']]);
        $this->actingAs($member);

        Livewire::test(EntryForm::class, ['workspaceId' => $workspace->id])
            ->assertDontSee('Gerenciar categorias')
            ->call('manageCategories')->assertForbidden();
        Livewire::test(CategoryManager::class, ['workspaceId' => $workspace->id])
            ->call('openManager', $workspace->id, 'expense')->assertForbidden();
    }

    public function test_entry_form_follows_category_changes_from_the_manager(): void
    {
        $user = User::factory()->create();
        $workspace = app(CreateWorkspace::class)->handle($user, 'Casa');
        $this->actingAs($user);
        $selected = $workspace->categories()->where('type', 'expense')->firstOrFail();

        Livewire::test(EntryForm::class, ['workspaceId' => $workspace->id])
            ->call('manageCategories')
            ->assertDispatched('open-category-manager', workspaceId: $workspace->id, type: 'expense')
            ->dispatch('categories-changed', workspaceId: $workspace->id, type: 'expense', createdId: 999)
            ->assertSet('form.category_id', 999)
            ->set('form.category_id', $selected->id)
            ->dispatch('categories-changed', workspaceId: $workspace->id, type: 'expense', deletedId: $selected->id)
            ->assertSet('form.category_id', null);

        Livewire::test(FinanceDashboard::class, ['workspaceId' => $workspace->id, 'month' => '2026-10', 'section' => 'entries'])
            ->set('categoryFilter', [(string) $selected->id, 'uncategorized'])
            ->dispatch('categories-changed', workspaceId: $workspace->id, type: 'expense', deletedId: $selected->id)
            ->assertSet('categoryFilter', ['uncategorized']);
    }
}
