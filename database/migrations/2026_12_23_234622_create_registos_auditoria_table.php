<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('registos_auditoria')) {
            return;
        }

        Schema::create('registos_auditoria', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('utilizador_id')->nullable()->constrained('utilizadores');
            $table->string('acao', 60);
            $table->string('entidade', 60);
            $table->unsignedBigInteger('entidade_id')->nullable();
            $table->text('detalhes')->nullable();
            $table->timestamp('ocorrido_em')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registos_auditoria');
    }
};
