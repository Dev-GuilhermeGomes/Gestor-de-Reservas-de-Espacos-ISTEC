<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\ConfirmAccountEmailChange;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    public function mostrar(Request $request): View
    {
        $user = $request->user();

        return $this->reactPage('account.profile', [
            'profile' => [
                'nome' => $user->nome,
                'email' => $user->email,
                'pendingEmail' => $user->pending_email,
                'morada' => $user->morada,
                'dataNascimento' => $user->data_nascimento?->format('Y-m-d'),
                'photoUrl' => $user->profile_photo_path
                    ? Storage::disk('public')->url($user->profile_photo_path)
                    : null,
                'twoFactorEnabled' => $user->two_factor_secret !== null,
            ],
        ]);
    }

    public function atualizar(Request $request): RedirectResponse
    {
        $user = $request->user();
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('utilizadores', 'email')->ignore($user),
                Rule::unique('utilizadores', 'pending_email')->ignore($user),
            ],
            'morada' => ['nullable', 'string', 'max:255'],
            'data_nascimento' => ['nullable', 'date', 'before:today'],
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $emailParaConfirmar = null;
        if ($dados['email'] !== $user->email && $dados['email'] !== $user->pending_email) {
            $user->pending_email = $dados['email'];
            $emailParaConfirmar = $dados['email'];
        }

        $user->nome = $dados['nome'];
        $user->morada = $dados['morada'] ?? null;
        $user->data_nascimento = $dados['data_nascimento'] ?? null;

        $fotografiaAnterior = $user->profile_photo_path;
        if ($request->hasFile('profile_photo')) {
            $user->profile_photo_path = $request->file('profile_photo')->store('profile-photos', 'public');
        }

        $user->save();

        if ($fotografiaAnterior !== null && $fotografiaAnterior !== $user->profile_photo_path) {
            Storage::disk('public')->delete($fotografiaAnterior);
        }

        if ($emailParaConfirmar !== null) {
            $this->enviarConfirmacaoEmail($user, $emailParaConfirmar);

            return back()->with('sucesso', "Enviámos um link de confirmação para {$emailParaConfirmar}. O e-mail atual mantém-se até confirmares.");
        }

        return back()->with('sucesso', 'Dados da conta atualizados com sucesso.');
    }

    public function reenviarConfirmacaoEmail(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! is_string($user->pending_email)) {
            return back()->withErrors(['email' => 'Não existe uma alteração de e-mail pendente.']);
        }

        $this->enviarConfirmacaoEmail($user, $user->pending_email);

        return back()->with('sucesso', 'Enviámos novamente o link de confirmação.');
    }

    public function cancelarAlteracaoEmail(Request $request): RedirectResponse
    {
        $user = $request->user();
        $user->pending_email = null;
        $user->save();

        return back()->with('sucesso', 'Alteração de e-mail cancelada.');
    }

    public function confirmarEmail(User $user, string $hash): RedirectResponse
    {
        abort_unless(
            is_string($user->pending_email) && hash_equals(sha1($user->pending_email), $hash),
            403,
        );

        $email = $user->pending_email;
        $emailJaUtilizado = User::query()
            ->where('email', $email)
            ->where($user->getKeyName(), '!=', $user->getKey())
            ->exists();

        abort_if($emailJaUtilizado, 409, 'Este endereço de e-mail já está associado a outra conta.');

        $user->email = $email;
        $user->pending_email = null;
        $user->save();

        return redirect()->route('login')->with('sucesso', 'E-mail confirmado. Já podes iniciar sessão com o novo endereço.');
    }

    public function atualizarPalavraPasse(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $request->user()->update(['password' => $dados['password']]);

        return back()->with('sucesso', 'Palavra-passe atualizada com sucesso.');
    }

    private function enviarConfirmacaoEmail(User $user, string $email): void
    {
        $url = URL::temporarySignedRoute(
            'account.email.verify',
            now()->addMinutes(60),
            ['user' => $user->getKey(), 'hash' => sha1($email)],
        );

        Notification::route('mail', [$email => $user->nome])
            ->notify(new ConfirmAccountEmailChange($user->nome, $url));
    }
}
