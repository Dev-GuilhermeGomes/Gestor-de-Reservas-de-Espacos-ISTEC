<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reservas')) {
            return;
        }

        Schema::create('reservas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('utilizador_id')->constrained('utilizadores');
            $table->foreignId('espaco_id')->constrained('espacos');
            $table->foreignId('tipo_utilizacao_id')->nullable()->constrained('tipos_utilizacao');
            $table->timestamp('inicio');
            $table->timestamp('fim');
            $table->unsignedInteger('participantes')->default(1);
            $table->text('motivo')->nullable();
            $table->string('estado', 20);
            $table->foreignId('decidido_por')->nullable()->constrained('utilizadores');
            $table->timestamp('decidido_em')->nullable();
            $table->text('justificacao_decisao')->nullable();
            $table->timestamps();

            $table->index(['espaco_id', 'estado', 'inicio']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservas');
    }
};
