<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
        'email_verification_required',
        'locale',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'email_verification_required' => 'boolean',
        'password' => 'hashed',
    ];



    public function needsEmailVerification(): bool
    {
        return $this->email_verification_required && ! $this->hasVerifiedEmail();
    }

    // Relationships

    public function videoCallFirstName(): string
    {
        $profile = $this->isPsychologist() ? $this->psychologistProfile : ($this->isPatient() ? $this->patientProfile : null);
        $firstName = trim((string) ($profile?->first_name ?? ''));

        return $firstName !== '' ? $firstName : (preg_split('/\s+/u', trim((string) $this->name), 2)[0] ?? '');
    }

    public function psychologistProfile()
    {
        return $this->hasOne(PsychologistProfile::class);
    }

    public function patientProfile()
    {
        return $this->hasOne(PatientProfile::class);
    }

    public function patientAppointments()
    {
        return $this->hasMany(Appointment::class, 'patient_id');
    }

    public function psychologistAppointments()
    {
        return $this->hasMany(Appointment::class, 'psychologist_id');
    }

    public function appNotifications()
    {
        return $this->hasMany(Notification::class);
    }

    public function blogs()
    {
        return $this->hasMany(Blog::class, 'author_id');
    }


    public function isAdmin()
{
        return strtoupper(trim((string) $this->role)) === 'ADMIN';
}

public function isPsychologist()
{
    return strtoupper(trim((string) $this->role)) === 'PSYCHOLOGIST';
}

public function isPatient()
{
    return strtoupper(trim((string) $this->role)) === 'PATIENT';
}

}
