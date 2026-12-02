<?php

namespace App\Http\Requests;

use App\Models\Espaco;
use App\Models\Reserva;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validação partilhada para criar (POST /reservar) e alterar (PUT /reservas/atualizar/{reserva}) uma reserva.
 */
class ReservaRequest extends FormRequest
{
    /**
     * A autorização (a reserva é do utilizador? ainda pode ser alterada?) é feita pela ReservaPolicy no controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $regras = [
            'data' => ['required', 'date', 'after_or_equal:today'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'hora_fim' => ['required', 'date_format:H:i', 'after:hora_inicio'],
            'espaco_id' => ['required', Rule::exists('espacos', 'id')->where('ativo', true)],
            'motivo' => ['required', 'string', 'max:255'],
        ];

        if ($this->estaACriar()) {
            $regras['tipo_utilizacao_id'] = ['required', 'integer', Rule::exists('tipos_utilizacao', 'id')];
            $regras['participantes'] = ['required', 'integer', 'min:1'];
        }

        return $regras;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'data.after_or_equal' => 'A data da reserva deve ser hoje ou posterior.',
        ];
    }

    /**
     * Regras de negócio que só fazem sentido depois de a data e as horas serem válidas.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->comeca()->lt(now()->addMinutes(Reserva::MINUTOS_ANTECEDENCIA))) {
                    $validator->errors()->add(
                        'hora_inicio',
                        'Tem de começar daqui a pelo menos '.Reserva::MINUTOS_ANTECEDENCIA.' minutos.',
                    );

                    return;
                }

                // ao alterar, o formulario nao tem participantes: contam os da reserva e o erro aparece na sala
                $participantes = $this->route('reserva')?->participantes ?? $this->integer('participantes');
                $capacidade = Espaco::whereKey($this->integer('espaco_id'))->value('capacidade');

                if ($participantes > $capacidade) {
                    $validator->errors()->add(
                        $this->estaACriar() ? 'participantes' : 'espaco_id',
                        "A sala só tem capacidade para {$capacidade} pessoas.",
                    );

                    return;
                }

                $salaIndisponivel = DB::table('indisponibilidades')
                    ->where('espaco_id', $this->integer('espaco_id'))
                    ->where('inicio', '<', $this->termina())
                    ->where('fim', '>', $this->comeca())
                    ->exists();

                if ($salaIndisponivel) {
                    $validator->errors()->add('espaco_id', 'A sala está indisponível nesse horário.');

                    return;
                }

                $salaOcupada = Reserva::sobrepostas($this->integer('espaco_id'), $this->comeca(), $this->termina())
                    ->when($this->route('reserva'), fn ($query, Reserva $reserva) => $query->whereKeyNot($reserva->getKey()))
                    ->exists();

                if ($salaOcupada) {
                    $validator->errors()->add('espaco_id', 'A sala já está reservada nesse horário.');
                }
            },
        ];
    }

    /**
     * Pedido de criação (POST /reservar)? Na alteração não há tipo de utilização nem participantes no formulário.
     */
    private function estaACriar(): bool
    {
        return $this->route('reserva') === null;
    }

    /**
     * Campos comuns a criar e alterar, já convertidos para gravar na reserva.
     *
     * @return array{espaco_id: int, motivo: string, inicio: Carbon, fim: Carbon}
     */
    public function dadosReserva(): array
    {
        return [
            'espaco_id' => $this->integer('espaco_id'),
            'motivo' => $this->string('motivo')->toString(),
            'inicio' => $this->comeca(),
            'fim' => $this->termina(),
        ];
    }

    /**
     * Data e hora de início juntas num único Carbon.
     */
    public function comeca(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $this->input('data').' '.$this->input('hora_inicio'));
    }

    /**
     * Data e hora de fim juntas num único Carbon.
     */
    public function termina(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $this->input('data').' '.$this->input('hora_fim'));
    }
}
