<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Membership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function submit(Request $r)
    {
        $page = $r->path();
        $data = $r->validate(['email' => ['required', 'email', 'max:255', Rule::when($page === 'register', 'unique:users')], 'name' => $page === 'register' ? 'required|string|max:80' : 'exclude', 'password' => match ($page) {
            'login' => 'required|string','forgot-password' => 'exclude',default => 'required|string|min:10|max:72|confirmed'
        }]);
        if ($page === 'forgot-password') {
            Password::sendResetLink($data);

            return back()->with('notice', 'If an account matches, check your inbox for a reset link.');
        }
        if ($page === 'reset-password') {
            $r->validate(['token' => 'required|string']);
            $status = Password::reset($r->only('token', 'email', 'password', 'password_confirmation'), function (User $u, $password) {
                $u->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            });

            return $status === Password::PASSWORD_RESET ? redirect('/login')->with('notice', 'Password updated.') : back()->withErrors(['email' => __($status)]);
        }
        if ($page === 'register') {
            Auth::login(Membership::register($data));
        } elseif (! Auth::attempt($data + ['active' => true], $r->boolean('remember'))) {
            return back()->withErrors(['email' => 'Check your credentials or contact support.']);
        }
        $r->session()->regenerate();

        return redirect($r->user()->admin ? '/admin' : '/dashboard');
    }

    public function update(Request $r)
    {
        $u = $r->user();
        $data = $r->validate(['name' => 'required|string|max:80', 'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($u)], 'current_password' => 'required|current_password', 'password' => 'nullable|string|min:10|max:72|confirmed']);
        if (empty($data['password'])) {
            unset($data['password']);
        } else {
            $u->setRememberToken(Str::random(60));
        }
        unset($data['current_password']);
        $u->update($data);

        return back()->with('notice', 'Profile saved.');
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect('/');
    }
}
