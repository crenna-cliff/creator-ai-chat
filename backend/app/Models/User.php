<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Account\Handle;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use InvalidArgumentException;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'handle', 'email', 'password', 'role', 'ai_paused', 'avatar_url'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            $handle = $user->getAttributeValue('handle');
            $handle = is_string($handle) ? $handle : '';

            if (! Handle::isValid($handle) || Handle::isReserved($handle)) {
                throw new InvalidArgumentException('A user needs a valid handle that is not a reserved name.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'ai_paused' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'fan_id');
    }

    public function isFan(): bool
    {
        return $this->role === UserRole::Fan;
    }

    public function isCreator(): bool
    {
        return $this->role === UserRole::Creator;
    }

    public function isTeam(): bool
    {
        return $this->role === UserRole::Team;
    }

    public function isStaff(): bool
    {
        return $this->isCreator() || $this->isTeam();
    }

    /**
     * @return HasOne<FanPreference, $this>
     */
    public function preference(): HasOne
    {
        return $this->hasOne(FanPreference::class);
    }
}
