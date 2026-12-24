<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('equipamentos')) {
            return;
        }

        Schema::create('equipamentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('espaco_id')->constrained('espacos');
            $table->string('nome', 100);
            $table->text('descricao')->nullable();
            $table->boolean('reservavel')->default(false);
            $table->boolean('ativo')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipamentos');
    }
};
