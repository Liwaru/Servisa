<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $primaryKey = 'id_user';

    public function getDisplayNameAttribute(): string
    {
        return trim((string) $this->nama_lengkap) ?: $this->username;
    }

    public function getProfilePhotoUrlAttribute(): ?string
    {
        return $this->profilePhotoDisk() ? route('dashboard.pelanggan.profile.photo') : null;
    }

    public function profilePhotoDisk(): ?string
    {
        $path = $this->foto_profil;
        if (! $path || ! preg_match('#^profile-photos/'.$this->id_user.'/[a-zA-Z0-9]+\.(jpg|jpeg|png|webp)$#', $path)) {
            return null;
        }
        // Preserve legacy paths without moving baseline files. Web-server rules deny their public URL.
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }

        return null;
    }

    public function kendaraan(): HasMany
    {
        return $this->hasMany(Kendaraan::class, 'id_pelanggan', 'id_user');
    }

    public function servis(): HasMany
    {
        return $this->hasMany(Servis::class, 'id_pelanggan', 'id_user');
    }

    public function penugasanMekanik(): HasMany
    {
        return $this->hasMany(PenugasanMekanik::class, 'id_mekanik', 'id_user');
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'no_hp',
        'username',
        'password',
        'level',
        'status_akun',
        'nama_lengkap',
        'email',
        'alamat',
        'foto_profil',
        'latitude',
        'longitude',
        'detail_alamat',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'level' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }
}
