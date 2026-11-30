<?php

namespace App\Filament\Auth;

use App\Services\GovernanceService;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Validation\ValidationException;

class Login extends BaseLogin
{
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label(__('loans.login_code_label'))
            ->placeholder(__('loans.login_code_placeholder'))
            ->required()
            ->autocomplete()
            ->autofocus();
    }

    public function authenticate(): ?LoginResponse
    {
        $response = parent::authenticate();

        if ($response !== null && GovernanceService::isMaintenanceActive()) {
            $user = Filament::auth()->user();

            if (! GovernanceService::canBypassMaintenance($user)) {
                Filament::auth()->logout();

                if (request()->hasSession()) {
                    request()->session()->invalidate();
                    request()->session()->regenerateToken();
                }

                throw ValidationException::withMessages([
                    'data.email' => __('settings.maintenance_login_denied'),
                ]);
            }
        }

        return $response;
    }
}
