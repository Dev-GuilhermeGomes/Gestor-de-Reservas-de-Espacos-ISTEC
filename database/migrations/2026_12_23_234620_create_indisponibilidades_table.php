<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('indisponibilidades')) {
            return;
        }

        Schema::create('indisponibilidades', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('espaco_id')->constrained('espacos');
            $table->timestamp('inicio');
            $table->timestamp('fim');
            $table->string('motivo', 100);
            $table->foreignId('criado_por')->nullable()->constrained('utilizadores');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indisponibilidades');
    }
};
