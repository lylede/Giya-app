<?php

use App\Actions\Auth\PasswordResetAction;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

new class extends Component
{
    public string $email = '';
    public ?string $successMessage = null;
    public ?string $warningMessage = null;
    public bool $codeSent = false;
    public string $code = '';

    public function sendLink(): void
    {
        $this->reset(['successMessage', 'warningMessage']);
        $this->validate(['email' => ['required', 'email']]);

        try {
            app(PasswordResetAction::class)->sendLink($this->email, request()->ip());
        } catch (ValidationException $exception) {
            $this->addError('email', $exception->validator->errors()->first('email'));
            return;
        } catch (\Throwable $exception) {
            $this->warningMessage = PasswordResetAction::mailFailedMessage();
            return;
        }

        // Same words whether or not the account exists.
        $this->successMessage = PasswordResetAction::sentMessage();
        $this->codeSent = true;
        $this->code = '';
    }

    public function verifyCode()
    {
        $this->reset(['warningMessage']);
        $this->validate(['code' => ['required', 'string']]);

        try {
            $token = app(PasswordResetAction::class)->verifyCode($this->email, $this->code);
        } catch (\RuntimeException $exception) {
            $this->successMessage = null;
            $this->addError('code', $exception->getMessage());
            return;
        }

        return redirect()->to(route('password.reset', ['token' => $token]).'?email='.urlencode(strtolower(trim($this->email))));
    }

    public function startOver(): void
    {
        $this->reset(['codeSent', 'code', 'successMessage', 'warningMessage']);
    }
};
?>

<div>
    @if ($successMessage)<div class="alert alert-success"><i class="bi bi-check-circle-fill"></i><span>{{ $successMessage }}</span></div>@endif
    @if ($warningMessage)<div class="alert alert-warning"><i class="bi bi-exclamation-triangle-fill"></i><span>{{ $warningMessage }}</span></div>@endif
    @error('email')<div class="alert alert-danger"><i class="bi bi-exclamation-circle-fill"></i><span>{{ $message }}</span></div>@enderror
    <p style="font-size: 0.8125rem;color:var(--text-muted);line-height:1.7;margin-bottom:20px">{{ __('giya.auth.forgot_lead') }}</p>
    @if (! $codeSent)
    <form wire:submit="sendLink">
        <div class="field"><label class="form-label" for="forgot-email">{{ __('giya.profile.email') }}</label><input id="forgot-email" type="email" wire:model="email" class="giya-input @error('email') is-invalid @enderror" placeholder="{{ __('giya.auth.email_ph') }}" required autofocus autocomplete="email"></div>
        <button type="submit" class="btn btn-primary btn-w-full" wire:loading.attr="disabled" wire:target="sendLink"><span wire:loading.remove wire:target="sendLink">{{ __('giya.auth.send_reset') }}</span><span wire:loading wire:target="sendLink">{{ __('giya.common.sending') }}</span></button>
    </form>
    @else
    @error('code')<div class="alert alert-danger"><i class="bi bi-exclamation-circle-fill"></i><span>{{ $message }}</span></div>@enderror
    <form wire:submit="verifyCode">
        <div class="field"><label class="form-label" for="reset-code">Reset code</label><input id="reset-code" type="text" wire:model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]*" placeholder="123456" class="giya-input @error('code') is-invalid @enderror" required autofocus></div>
        <button type="submit" class="btn btn-primary btn-w-full" wire:loading.attr="disabled" wire:target="verifyCode">Continue</button>
    </form>
    <p style="font-size:0.8125rem;margin-top:12px;text-align:center"><button type="button" wire:click="sendLink" class="btn btn-outline btn-w-full">Send a new code</button></p>
    <p style="font-size:0.8125rem;text-align:center"><a href="#" wire:click.prevent="startOver" style="color:var(--text-muted)">Use a different email</a></p>
    @endif
    <p class="auth-footer"><a href="{{ route('login') }}" wire:navigate style="color:var(--text-muted);font-weight:400">{{ __('giya.auth.back_sign_in') }}</a></p>
</div>



