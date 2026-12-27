<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEFAULTS = [
        'income' => ['Salário', 'Renda extra', 'Reembolsos', 'Outros'],
        'investment' => ['Reserva de emergência', 'Renda fixa', 'Renda variável', 'Previdência', 'Outros'],
    ];

    public function up(): void
    {
        // Cada passo verifica o estado atual para que a migração possa ser retomada se parar no meio
        // (no MySQL, alterações de estrutura não são desfeitas quando um passo seguinte falha).
        if (! Schema::hasColumn('categories', 'type')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->string('type')->default('expense');
            });
        }
        // O índice novo é criado antes de remover o antigo: no MySQL, a chave estrangeira de
        // workspace_id usa o índice único antigo e só permite removê-lo quando outro índice começa
        // pela mesma coluna.
        if (! Schema::hasIndex('categories', ['workspace_id', 'type', 'name'], 'unique')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->unique(['workspace_id', 'type', 'name']);
            });
        }
        if (Schema::hasIndex('categories', ['workspace_id', 'name'], 'unique')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->dropUnique(['workspace_id', 'name']);
            });
        }

        $now = now();
        foreach (DB::table('workspaces')->pluck('id') as $workspaceId) {
            foreach (self::DEFAULTS as $type => $names) {
                DB::table('categories')->insertOrIgnore(array_map(fn ($name) => [
                    'workspace_id' => $workspaceId, 'type' => $type, 'name' => $name, 'created_at' => $now, 'updated_at' => $now,
                ], $names));
            }
        }

        // Lançamentos de receita ou investimento que usavam uma categoria antiga (agora de despesa)
        // passam para a categoria de mesmo nome do seu tipo, criada quando ainda não existir.
        $mismatched = DB::table('entries')
            ->join('categories', 'categories.id', '=', 'entries.category_id')
            ->whereColumn('entries.type', '!=', 'categories.type')
            ->select('entries.id', 'entries.workspace_id', 'entries.type', 'categories.name')
            ->get();
        foreach ($mismatched as $entry) {
            DB::table('categories')->insertOrIgnore([
                'workspace_id' => $entry->workspace_id, 'type' => $entry->type, 'name' => $entry->name, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $categoryId = DB::table('categories')->where(['workspace_id' => $entry->workspace_id, 'type' => $entry->type, 'name' => $entry->name])->value('id');
            DB::table('entries')->where('id', $entry->id)->update(['category_id' => $categoryId]);
        }
    }

    public function down(): void
    {
        $others = DB::table('categories')->where('type', '!=', 'expense')->get();
        foreach ($others as $category) {
            $expenseId = DB::table('categories')->where(['workspace_id' => $category->workspace_id, 'type' => 'expense', 'name' => $category->name])->value('id');
            DB::table('entries')->where('category_id', $category->id)->update(['category_id' => $expenseId]);
        }
        DB::table('categories')->where('type', '!=', 'expense')->delete();

        Schema::table('categories', function (Blueprint $table) {
            $table->unique(['workspace_id', 'name']);
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['workspace_id', 'type', 'name']);
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
