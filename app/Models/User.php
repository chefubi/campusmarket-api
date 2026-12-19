<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    // Fields that may be filled in bulk with User::create([...]).
    // "role" is deliberately NOT here: nobody can make themselves admin by sending extra fields.
    protected $fillable = ['name', 'email', 'password', 'phone'];

    // Fields never sent out when a user is turned into JSON.
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',     // Laravel hashes the password automatically when saving
            'phone' => 'encrypted',      // Chapter 4: stored encrypted in the database, readable through the model
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    // Relationships: "a user has many listings", "a user has one wallet", ...
    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'buyer_id');
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }
}
