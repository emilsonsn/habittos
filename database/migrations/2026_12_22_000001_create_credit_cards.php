<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedBigInteger('limit_cents');
            $table->unsignedTinyInteger('closing_day');
            $table->unsignedTinyInteger('due_day');
            $table->timestamps();
        });
        Schema::create('credit_card_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_card_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->date('purchased_on');
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedSmallInteger('installments');
            $table->timestamps();
        });
        Schema::create('credit_card_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_card_purchase_id')->constrained()->cascadeOnDelete();
            $table->string('invoice_month', 7);
            $table->unsignedSmallInteger('number');
            $table->unsignedBigInteger('amount_cents');
            $table->timestamps();
            $table->index('invoice_month');
        });
        Schema::create('credit_card_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_card_id')->constrained()->cascadeOnDelete();
            $table->string('month', 7);
            $table->foreignId('entry_id')->unique()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['credit_card_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_card_invoices');
        Schema::dropIfExists('credit_card_installments');
        Schema::dropIfExists('credit_card_purchases');
        Schema::dropIfExists('credit_cards');
    }
};
