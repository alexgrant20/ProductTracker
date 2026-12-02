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

<div class="grid min-h-[calc(100dvh-1.75rem)] place-items-center">
    <x-card class="w-full max-w-sm !p-6">
        <form wire:submit="login" class="space-y-4">
            <x-page-header title="GraciaBakeHouse" :date="false" />
            <span class="grid size-12 place-items-center rounded-xl bg-leaf text-xl font-extrabold text-ink" aria-hidden="true">G</span>
            <p class="text-sm text-muted">Sign in to record sales.</p>
            <x-input label="Email" wire:model="email" type="email" autocomplete="username" autofocus />
            @error('email') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
            <x-input label="Password" wire:model="password" type="password" autocomplete="current-password" />
            @error('password') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
            <label class="flex items-center gap-2 text-sm">
                <input wire:model="remember" type="checkbox" class="size-4 rounded accent-moss focus-visible:outline-moss"> Remember me
            </label>
            <x-button type="submit" variant="primary" class="w-full">
                <span wire:loading.remove wire:target="login">Sign in</span>
                <span wire:loading wire:target="login">Signing in…</span>
            </x-button>
        </form>
    </x-card>
</div>
