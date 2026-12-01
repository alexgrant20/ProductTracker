<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

new #[Title('Sign in')] class extends Component
{
    #[Validate('required|email')]
    public string $email = '';

    #[Validate('required')]
    public string $password = '';

    public bool $remember = false;

    public function login(): void
    {
        $this->validate();

        $key = 'login:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('email', 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.');

            return;
        }

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($key);

            $this->addError('email', 'Incorrect email or password.');

            return;
        }

        RateLimiter::clear($key);
        session()->regenerate();

        $this->redirectRoute('dashboard', absolute: false); // full reload: CSRF token changed after session regenerate
    }
};
?>

<div class="flex min-h-[80vh] items-center justify-center">
    <form wire:submit="login" class="card w-full max-w-sm space-y-4 p-6">
        <div>
            <h1 class="text-xl font-bold text-emerald-700">GraciaBakeHouse</h1>
            <p class="text-sm text-slate-500">Sign in to record sales.</p>
        </div>
        <label class="block space-y-1">
            <span class="text-sm font-medium">Email</span>
            <input wire:model="email" type="email" autocomplete="username" class="field" autofocus>
            @error('email') <span class="text-sm text-rose-600">{{ $message }}</span> @enderror
        </label>
        <label class="block space-y-1">
            <span class="text-sm font-medium">Password</span>
            <input wire:model="password" type="password" autocomplete="current-password" class="field">
            @error('password') <span class="text-sm text-rose-600">{{ $message }}</span> @enderror
        </label>
        <label class="flex items-center gap-2 text-sm">
            <input wire:model="remember" type="checkbox" class="rounded"> Remember me
        </label>
        <button class="btn w-full bg-emerald-700 py-2.5 text-white hover:bg-emerald-800">
            <span wire:loading.remove wire:target="login">Sign in</span>
            <span wire:loading wire:target="login">Signing in…</span>
        </button>
    </form>
</div>
