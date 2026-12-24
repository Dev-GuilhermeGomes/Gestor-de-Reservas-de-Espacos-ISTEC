<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('espacos')) {
            return;
        }

        Schema::create('espacos', function (Blueprint $table): void {
            $table->id();
            $table->string('edificio', 100);
            $table->string('nome', 100);
            $table->string('tipo', 30);
            $table->unsignedInteger('capacidade');
            $table->integer('piso')->nullable();
            $table->text('descricao')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('espacos');
    }
};
