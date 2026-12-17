<?php

namespace Database\Factories;

use App\Enums\GoogleConnectionStatus;
use App\Models\GoogleConnection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Uso: `GoogleConnectionFactory::new()->create()` (o modelo não usa HasFactory). Conta conectada, token válido por 1 hora.
 *
 * @extends Factory<GoogleConnection>
 */
class GoogleConnectionFactory extends Factory
{
    protected $model = GoogleConnection::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'account_email' => 'fluxie@gmail.com', 'access_token' => 'tok', 'refresh_token' => 'ref',
            'expires_at' => now()->addHour(), 'status' => GoogleConnectionStatus::CONNECTED, 'connected_at' => now(),
        ];
    }
}
