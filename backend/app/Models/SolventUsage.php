<?php

namespace App\Models;

use App\Models\Concerns\HasCorrection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Pengambilan solvent dari saldo hasil recovery. Tidak terkait batch: solvent yang
 * dipakai tidak masuk ke mesin reclaimer, hanya mengurangi saldo.
 */
class SolventUsage extends Model
{
    use HasCorrection, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'weight' => 'float',
            'balance_after' => 'float',
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by')->withTrashed();
    }

    /** Mutasi keluar di buku besar saat solvent ini diambil. */
    public function withdrawal(): HasOne
    {
        return $this->hasOne(SolventLedger::class)->where('type', 'out');
    }

    /**
     * Saldo tepat sebelum solvent diambil, dari buku besar (ikut bergeser bila saldo awal
     * dikoreksi). Koreksi berat tidak mengubah saldo saat itu, jadi tidak dihitung dari
     * saldo sesudah + berat.
     */
    public function balanceBefore(): float
    {
        return $this->withdrawal?->previous_balance ?? round($this->balance_after + $this->weight, 2);
    }

    public function present(): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'shift_id' => $this->shift_id,
            'shift' => $this->shift?->name,
            'regu' => $this->regu,
            'weight' => $this->weight,
            'purpose' => $this->purpose,
            'notes' => $this->notes,
            'balance_before' => $this->balanceBefore(),
            'balance_after' => $this->balance_after,
            'used_by' => $this->user?->name,
            'recorded_at' => $this->created_at?->toIso8601String(),
            'correction' => $this->correctionSummary(),
        ];
    }
}
