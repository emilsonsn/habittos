<?php

use App\Enums\FinanceSection;
use App\Enums\GoalSection;
use App\Enums\NoteSection;
use App\Enums\StudySection;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\GoalController;
use App\Http\Controllers\MonthlyEntriesReportController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\StudyController;
use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Middleware\EnsureFirstWorkspace;
use App\Models\Workspace;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/home');
// Chamado pelo Telegram, sem sessão nem CSRF; o controller confere o segredo do webhook.
Route::post('/telegram/webhook', TelegramWebhookController::class)->withoutMiddleware('web')->name('telegram.webhook');
Route::middleware('guest')->group(function () {
    Route::view('/entrar', 'auth.login')->name('login');
    Route::post('/entrar', [AuthController::class, 'login'])->middleware('throttle:6,1');
    Route::view('/cadastro', 'auth.register')->name('register');
    Route::post('/cadastro', [AuthController::class, 'register'])->middleware('throttle:6,1');
});
Route::middleware(['auth', EnsureFirstWorkspace::class])->group(function () {
    Route::post('/sair', [AuthController::class, 'logout'])->name('logout');
    Route::view('/primeiro-ambiente', 'workspaces.onboarding')->name('onboarding');
    Route::get('/home', [WorkspaceController::class, 'index'])->name('home');
    Route::redirect('/ambientes', '/home')->name('workspaces.index');
    Route::post('/ambientes', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('/ambientes/selecionar', [WorkspaceController::class, 'select'])->name('workspaces.select');
    Route::prefix('ambientes/{workspace}')->middleware('workspace')->group(function () {
        Route::get('/capa', [WorkspaceController::class, 'cover'])->name('workspaces.cover');
        Route::get('/configuracoes', fn (Workspace $workspace) => view('settings.index', compact('workspace')))->name('settings.index');
        Route::get('/financeiro/lancamentos/relatorio', MonthlyEntriesReportController::class)
            ->middleware('workspace:finance.view')->name('finance.entries.report');
        Route::post('/financeiro/abrir-mes', [FinanceController::class, 'openMonth'])->middleware(['workspace:finance.view', 'workspace:finance.create', 'workspace:budget.manage'])->name('finance.open-month');
        foreach (FinanceSection::cases() as $section) {
            Route::get($section->path(), [FinanceController::class, 'index'])
                ->defaults('section', $section->value)
                ->middleware('workspace:finance.view')->name($section->routeName());
        }
        Route::get('/lancamentos/novo', [FinanceController::class, 'create'])->middleware('workspace:finance.create')->name('entries.create');
        Route::post('/lancamentos', [FinanceController::class, 'store'])->middleware('workspace:finance.create')->name('entries.store');
        Route::get('/lancamentos/{entry}/editar', [FinanceController::class, 'edit'])->middleware('workspace:finance.update')->name('entries.edit');
        Route::put('/lancamentos/{entry}', [FinanceController::class, 'update'])->middleware('workspace:finance.update')->name('entries.update');
        Route::delete('/lancamentos/{entry}', [FinanceController::class, 'destroy'])->middleware('workspace:finance.delete')->name('entries.destroy');
        Route::put('/orcamento', [FinanceController::class, 'budget'])->middleware('workspace:budget.manage')->name('budget.update');
        Route::post('/categorias', [FinanceController::class, 'category'])->middleware('workspace:budget.manage')->name('categories.store');
        Route::get('/membros', [WorkspaceController::class, 'members'])->middleware('workspace:members.manage')->name('members.index');
        Route::post('/membros', [WorkspaceController::class, 'saveMember'])->middleware('workspace:members.manage')->name('members.store');
        Route::delete('/membros/{user}', [WorkspaceController::class, 'removeMember'])->middleware('workspace:members.manage')->name('members.destroy');
        foreach (GoalSection::cases() as $section) {
            Route::get($section->path(), [GoalController::class, 'index'])->defaults('section', $section->value)
                ->middleware('workspace:goals.view')->name($section->routeName());
        }
        Route::post('/metas', [GoalController::class, 'store'])->middleware('workspace:goals.manage')->name('goals.store');
        Route::put('/metas/{goal}', [GoalController::class, 'update'])->middleware('workspace:goals.manage')->name('goals.update');
        Route::delete('/metas/{goal}', [GoalController::class, 'destroy'])->middleware('workspace:goals.manage')->name('goals.destroy');
        foreach (StudySection::cases() as $section) {
            Route::get($section->path(), [StudyController::class, 'index'])->defaults('section', $section->value)
                ->middleware('workspace:studies.view')->name($section->routeName());
        }
        Route::get('/estudos/arquivos/{material}', [StudyController::class, 'file'])
            ->middleware('workspace:studies.view')->whereNumber('material')->name('studies.file');
        Route::get('/rotina', fn (Workspace $workspace) => view('routine.index', compact('workspace')))
            ->middleware('workspace:routine.view')->name('routine.index');
        foreach (NoteSection::cases() as $section) {
            Route::get($section->path(), [NoteController::class, 'index'])->defaults('section', $section->value)
                ->middleware('workspace:notes.view')->name($section->routeName());
        }
    });
});
