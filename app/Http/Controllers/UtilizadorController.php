<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Espaco;

class UtilizadorController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {

     $dados =$request->validate([
        'filtro' => 'sometimes|in:aprovadas,recusadas,todos',
     ]);
        $filtro = $dados['filtro'] ?? 'aprovadas';
        


        $consulta = auth()->user()->reservas()
        ->where('estado', '!=', 'CANCELADA')
        ->with('espaco');

    if ($filtro === 'aprovadas') {
        $consulta->where('estado', 'APROVADA');
    } elseif ($filtro === 'recusadas') {
        $consulta->where('estado', 'RECUSADA');
    }

    $reservas = $consulta->get();

    return view('utilizadores.reservas', compact('reservas', 'filtro'));
}

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    public function atualizarReserva(Request $request, string $id)
    {
        $reserva = auth()->user()->reservas()->findOrFail($id);// vai buscar a reserva do user logado, se nao existir da erro 404

         $estadosPermitidos = ['PENDENTE', 'APROVADA'];// so pode alterar se estiver pendente ou aprovada
        if(!in_array($reserva->estado, $estadosPermitidos, true))
            {
                return redirect()->route('reservas.index')->with('erro', 'Não é possível alterar uma reserva que não esteja pendente ou aprovada.');       

        }


         if ($reserva->inicio->lt(now()->addMinutes(30))) {
            return redirect()->route('reservas.index')->with('erro', 'Não é possível alterar uma reserva que vá começar em menos de 30 minutos.');
            }
            

//dados vai ficar com os dados do form, validados pelas regras de validação
        $dados = $request->validate([ //reguest =dados do form, vem com o token de segurança, validate = valida os dados do form
            'data' => 'required|date|after_or_equal:today',// nao pode ser uma data passada
            'hora_inicio' => 'required|date_format:H:i',
            'hora_fim' => 'required|date_format:H:i|after:hora_inicio', // tem que ser depois da hora de inicio
            'espaco_id' => 'required|exists:espacos,id',
            'motivo' => 'required|string|max:255',


        ],
        [
            'data.after_or_equal' => 'A data da reserva deve ser hoje ou posterior', // deixar a mensagem em portugues

        ]
        );// parenteses retos pq vai ser um array de regras de validação


        //deixar a hora e data juntas num unico campo, para poder comparar com a hora atual
        $comeca = \Carbon\Carbon::createFromFormat('Y-m-d H:i', $dados['data'] . ' ' . $dados['hora_inicio']);
        $termina = \Carbon\Carbon::createFromFormat('Y-m-d H:i', $dados['data'] . ' ' . $dados['hora_fim']);

        //A nova hora esta em 30min?

        if($comeca->lt(now()->addMinutes(30)))
            {
                return back()
                    ->withInput()
                    ->withErrors(['hora_inicio' => 'Tem de começar daqui a pelo menos 30 minutos.']);

        }

        $reserva->espaco_id   = $dados['espaco_id'];
        $reserva->motivo     = $dados['motivo'];
        $reserva->inicio  = $comeca;
        $reserva->fim = $termina;
        $reserva->estado     = 'PENDENTE';
        $reserva->save();


        return redirect()->route('reservas.index')->with('sucesso', 'Reserva alterada.');
    }


    /**
     * Remove the specified resource from storage.
     */
    public function alterarReserva(string $id)
    {
        // ver a reserva se for do user
        $reserva = auth()->user()->reservas()->findOrFail($id);

        
        $estadosPermitidos = ['PENDENTE', 'APROVADA'];
        
        if(!in_array($reserva->estado, $estadosPermitidos, true))
            {
                return back()->with('erro', 'Não é possível alterar uma reserva que não esteja pendente ou aprovada.');       

        }

        
        if ($reserva->inicio->lt(now()->addMinute(30))) {
            return back()->with('erro', 'Não é possível alterar uma reserva que vá começar em menos de 30 minutos.');
            }
            
            $espacos = Espaco::where('ativo', true)->get(); // so salas que podem ser reservadas
            
            return view('utilizadores.alterarReserva', compact('reserva', 'espacos'));
}

    public function cancelarReserva(string $id)
    {
        // ver a reserva se for do user
        $reserva = auth()->user()->reservas()->findOrFail($id);

        //so 'e cancelavel se :
        $estadosPermitidos = ['PENDENTE', 'APROVADA'];

        if(!in_array($reserva->estado, $estadosPermitidos, true))
        {
            return back()->with('erro', 'Não é possível cancelar uma reserva que não esteja pendente ou aprovada.');       

        }

        if ($reserva->inicio->lt(now()->addMinute(30))) {
            return back()->with('erro', 'Não é possível cancelar uma reserva que vá começar em menos de 30 minutos.');
        }
        $reserva->estado = 'CANCELADA';
        $reserva->save();
        return back()->with('sucesso', 'Reserva cancelada.');
    }

} 
