<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::hasTable('ext_bxbooks_kinds') || Schema::create('ext_bxbooks_kinds', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->string('account', 9)->nullable();
            $table->string('category', 60)->nullable();
            $table->timestamps();
        });
        Schema::hasTable('ext_bxbooks_repeats') || Schema::create('ext_bxbooks_repeats', function (Blueprint $table): void {
            $table->id();
            $this->both($table);
            $table->unsignedTinyInteger('every')->default(1);
            $table->date('starts_on');
            $table->date('next_on')->nullable()->index();
            $table->unsignedSmallInteger('made')->default(0);
            $table->date('ends_on')->nullable();
            $table->timestamps();
        });
        Schema::hasTable('ext_bxbooks_costs') || Schema::create('ext_bxbooks_costs', function (Blueprint $table): void {
            $table->id();
            $this->both($table);
            $table->date('paid_on')->index();
            $table->unsignedTinyInteger('months')->default(1);
            $table->string('number', 36)->nullable();
            $table->string('file', 160)->nullable();
            $table->foreignId('repeat_id')->nullable()->constrained('ext_bxbooks_repeats')->nullOnDelete();
            $table->timestamps();
            $table->unique(['repeat_id', 'paid_on']);
        });
        Schema::hasTable('ext_bxbooks_refunds') || Schema::create('ext_bxbooks_refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transaction_id')->constrained('invoice_transactions')->cascadeOnDelete();
            $table->decimal('amount', 17, 2);
            $table->dateTime('at')->index();
        });
        Schema::hasTable('ext_bxbooks_sent') || Schema::create('ext_bxbooks_sent', function (Blueprint $table): void {
            $table->id();
            $table->string('what', 8);
            $table->unsignedBigInteger('of');
            $table->string('state', 8)->index();
            $table->string('far', 60)->nullable();
            $table->boolean('paper')->default(false);
            $table->string('said', 300)->nullable();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->dateTime('next_at')->nullable();
            $table->timestamps();
            $table->unique(['what', 'of']);
        });
        Schema::hasTable('ext_bxbooks_state') || Schema::create('ext_bxbooks_state', function (Blueprint $table): void {
            $table->string('name', 20)->primary();
            $table->text('value')->nullable();
        });
        DB::table('ext_bxbooks_kinds')->exists() || DB::table('ext_bxbooks_kinds')->insert(array_map(fn (string $name): array => ['name' => $name, 'created_at' => now(), 'updated_at' => now()], ['Servers', 'Domains', 'Licences and programs', 'Advertising', 'Wages and helpers', 'Office', 'Advice and insurance', 'Other']));
    }

    /** What a cost and a cost that comes again have in common. */
    private function both(Blueprint $table): void
    {
        $table->string('what', 160);
        $table->string('who', 120)->nullable();
        $table->foreignId('kind_id')->nullable()->constrained('ext_bxbooks_kinds')->nullOnDelete();
        $table->decimal('amount', 17, 2);
        $table->string('currency', 3);
        $table->decimal('tax_rate', 5, 2)->default(0);
        $table->string('node', 80)->nullable();
        $table->json('products')->nullable();
    }

    public function down(): void
    {
        foreach (['state', 'sent', 'refunds', 'costs', 'repeats', 'kinds'] as $one) {
            Schema::dropIfExists("ext_bxbooks_$one");
        }
    }
};
