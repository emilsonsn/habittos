<?php

namespace Tests\Feature;

use App\Livewire\GoalsBoard;
use App\Models\GoalComment;
use App\Models\User;
use App\Services\CreateWorkspace;
use App\Services\ManageGoals;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GoalCommentsTest extends TestCase
{
    use RefreshDatabase;

    private function setupGoal(): array
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $workspace = app(CreateWorkspace::class)->handle($user, 'Pessoal');
        $goal = app(ManageGoals::class)->save($workspace, [
            'title' => 'Correr 5 km', 'period' => 'annual', 'year' => 2026,
            'priority' => 'high', 'status' => 'in_progress', 'progress_percent' => 40,
        ]);

        return [$workspace, $goal];
    }

    public function test_comments_can_be_added_and_removed_without_saving_goal_edits(): void
    {
        [$workspace, $goal] = $this->setupGoal();
        $board = Livewire::test(GoalsBoard::class, ['workspaceId' => $workspace->id])->set('yearFilter', 2026)
            ->call('openDetails', $goal->id)->assertSee('goal-detail-drawer', false)
            ->set('form.title', 'Rascunho não salvo')->set('commentBody', "  Primeiro treino\nFoi bem!  ")
            ->call('addComment')->assertHasNoErrors()->assertSet('commentBody', '')
            ->assertSet('form.title', 'Rascunho não salvo')->assertSet('formOpen', true)->assertSee('Primeiro treino');
        $comment = $goal->comments()->sole();
        $this->assertSame("Primeiro treino\nFoi bem!", $comment->body);
        $this->assertSame(auth()->id(), $comment->user_id);
        $this->assertSame('Correr 5 km', $goal->fresh()->title);
        $board->call('closeForm')->call('openDetails', $goal->id)->assertSee('Primeiro treino')
            ->call('deleteComment', $comment->id)->assertHasNoErrors()->assertDontSee('Primeiro treino');
        $this->assertDatabaseCount('goal_comments', 0);
    }

    public function test_comments_are_validated_and_rendered_as_plain_text(): void
    {
        [$workspace, $goal] = $this->setupGoal();
        $board = Livewire::test(GoalsBoard::class, ['workspaceId' => $workspace->id])->set('yearFilter', 2026)
            ->call('openDetails', $goal->id);
        foreach (['', '   ', str_repeat('a', 5001)] as $invalid) {
            $board->set('commentBody', $invalid)->call('addComment')->assertHasErrors('commentBody');
        }
        $this->assertDatabaseCount('goal_comments', 0);
        $board->set('commentBody', '<script>alert(1)</script>')->call('addComment')->assertHasNoErrors()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_readers_can_read_comments_but_cannot_add_or_remove_them(): void
    {
        [$workspace, $goal] = $this->setupGoal();
        $comment = app(ManageGoals::class)->addComment($workspace, $goal->id, 'Registro do autor');
        $reader = User::factory()->create();
        $workspace->members()->attach($reader, ['permissions' => ['goals.view']]);
        $this->actingAs($reader);
        Livewire::test(GoalsBoard::class, ['workspaceId' => $workspace->id])->set('yearFilter', 2026)
            ->call('openDetails', $goal->id)->assertSee('Registro do autor')
            ->assertDontSee('wire:submit="addComment"', false)->assertDontSee('wire:click="deleteComment(', false)
            ->set('commentBody', 'Proibido')->call('addComment')->assertForbidden();
        Livewire::test(GoalsBoard::class, ['workspaceId' => $workspace->id])->set('yearFilter', 2026)
            ->call('openDetails', $goal->id)->call('deleteComment', $comment->id)->assertForbidden();
        $this->assertDatabaseCount('goal_comments', 1);
    }

    public function test_comment_deletion_is_scoped_to_the_open_goal_and_workspace(): void
    {
        [$workspace, $goal] = $this->setupGoal();
        $otherGoal = $goal->replicate();
        $otherGoal->save();
        $comment = app(ManageGoals::class)->addComment($workspace, $otherGoal->id, 'Outra meta');
        $otherWorkspace = app(CreateWorkspace::class)->handle(auth()->user(), 'Outro');
        $foreignGoal = $goal->replicate();
        $foreignGoal->workspace_id = $otherWorkspace->id;
        $foreignGoal->save();
        $foreignComment = app(ManageGoals::class)->addComment($otherWorkspace, $foreignGoal->id, 'Privado');
        foreach ([$comment, $foreignComment] as $outsideComment) {
            try {
                Livewire::test(GoalsBoard::class, ['workspaceId' => $workspace->id])->set('yearFilter', 2026)
                    ->call('openDetails', $goal->id)->assertDontSee('Outra meta')->assertDontSee('Privado')
                    ->call('deleteComment', $outsideComment->id);
                $this->fail('Um comentário de outra meta não pode ser removido.');
            } catch (ModelNotFoundException) {
                $this->assertDatabaseHas('goal_comments', ['id' => $outsideComment->id]);
            }
        }
        $this->assertDatabaseCount('goal_comments', 2);
    }

    public function test_comments_are_paginated_and_deleted_with_the_goal(): void
    {
        [$workspace, $goal] = $this->setupGoal();
        foreach (range(1, 12) as $number) {
            app(ManageGoals::class)->addComment($workspace, $goal->id, 'Comentário '.$number);
        }
        Livewire::test(GoalsBoard::class, ['workspaceId' => $workspace->id])->set('yearFilter', 2026)
            ->assertViewHas('goals', fn ($goals) => $goals->first()->comments_count === 12)
            ->call('openDetails', $goal->id)->assertViewHas('comments', fn ($comments) => $comments->count() === 10 && $comments->total() === 12)
            ->call('nextPage', 'commentsPage')->assertViewHas('comments', fn ($comments) => $comments->count() === 2)
            ->set('commentBody', 'Mais recente')->call('addComment')->assertSee('Mais recente')
            ->call('deleteGoal', $goal->id)->assertSet('formOpen', false);
        $this->assertSame(0, GoalComment::count());
    }

    public function test_status_views_filter_existing_goals_without_affecting_other_filters(): void
    {
        [$workspace, $goal] = $this->setupGoal();
        app(ManageGoals::class)->save($workspace, array_replace($goal->toArray(), ['title' => 'Meta concluída', 'status' => 'completed']));
        $board = Livewire::test(GoalsBoard::class, ['workspaceId' => $workspace->id])->set('yearFilter', 2026)
            ->call('selectStatusView', 'pending')->assertSee('Correr 5 km')->assertDontSee('Meta concluída')
            ->call('selectStatusView', 'completed')->assertDontSee('Correr 5 km')->assertSee('Meta concluída')
            ->call('selectStatusView', 'not_done')->assertViewHas('total', 0)
            ->call('selectStatusView', 'all')->assertViewHas('total', 2);
        $board->set('search', 'Correr')->call('selectStatusView', 'pending')->assertViewHas('total', 1)->assertSet('search', 'Correr');
    }
}
