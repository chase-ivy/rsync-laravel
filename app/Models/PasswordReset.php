<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One row of `password_resets` = a 6-digit reset code (RSYNC's own table). */
class PasswordReset extends Model
{
    protected $table = 'password_resets';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'email',
        'otp',
        'code_hash',     // Hash::make of the 6-digit code (Phase A); `otp` stays empty for new codes
        'attempts',      // wrong tries, counted in the database
        'expires_at',
        'used',
    ];

    protected $hidden = [
        'otp', 'code_hash',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used' => 'boolean',
            'attempts' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}