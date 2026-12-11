<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Registration extends Model
{
    protected $fillable = [
        'patient_id',
        'therapy_type_id',
        'schedule_id',
        'duration_hours',
        'patient_type',
        'registration_date',
        'status',
        'notes',
        'payment_proof_path',
        'payment_sender_name',
        'payment_amount',
        'payment_proof_uploaded_at',
    ];

    protected $casts = [
        'registration_date'         => 'date',
        'duration_hours'            => 'decimal:1',
        'payment_amount'            => 'decimal:2',
        'payment_proof_uploaded_at' => 'datetime',
    ];

    // Path file tidak dikirim ke frontend; cukup flag + URL terproteksi
    protected $hidden = ['payment_proof_path'];

    protected $appends = ['has_payment_proof', 'payment_proof_is_pdf'];

    public function getHasPaymentProofAttribute(): bool
    {
        return ! empty($this->payment_proof_path);
    }

    public function getPaymentProofIsPdfAttribute(): bool
    {
        return $this->payment_proof_path
            && str_ends_with(strtolower($this->payment_proof_path), '.pdf');
    }

    /** Total biaya sesuai terapi yang dituju (harga per jam × durasi). */
    public function getTotalCostAttribute(): float
    {
        return (float) ($this->therapyType?->price_per_hour ?? 0) * (float) ($this->duration_hours ?? 1);
    }

    // ─── Relasi ───────────────────────────────────────────────

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function therapyType(): BelongsTo
    {
        return $this->belongsTo(TherapyType::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }
}
