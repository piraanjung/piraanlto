<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LotteryEntry extends Model
{
    use HasFactory;

    public const BET_TYPES = [
        '2_top' => [
            'label' => '2 ตัวบน',
            'short' => '2 บน',
            'digits' => 2,
            'badge' => 'bg-sky-50 text-sky-700 ring-sky-600/20',
            'accent' => 'text-sky-600',
            'bar' => 'bg-sky-500',
        ],
        '2_bottom' => [
            'label' => '2 ตัวล่าง',
            'short' => '2 ล่าง',
            'digits' => 2,
            'badge' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
            'accent' => 'text-indigo-600',
            'bar' => 'bg-indigo-500',
        ],
        '3_top' => [
            'label' => '3 ตัวบน',
            'short' => '3 บน',
            'digits' => 3,
            'badge' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            'accent' => 'text-emerald-600',
            'bar' => 'bg-emerald-500',
        ],
        '3_tod' => [
            'label' => '3 ตัวโต๊ด',
            'short' => '3 โต๊ด',
            'digits' => 3,
            'badge' => 'bg-teal-50 text-teal-700 ring-teal-600/20',
            'accent' => 'text-teal-600',
            'bar' => 'bg-teal-500',
        ],
        'run_top' => [
            'label' => 'วิ่งบน',
            'short' => 'วิ่งบน',
            'digits' => 1,
            'badge' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            'accent' => 'text-amber-600',
            'bar' => 'bg-amber-500',
        ],
        'run_bottom' => [
            'label' => 'วิ่งล่าง',
            'short' => 'วิ่งล่าง',
            'digits' => 1,
            'badge' => 'bg-orange-50 text-orange-700 ring-orange-600/20',
            'accent' => 'text-orange-600',
            'bar' => 'bg-orange-500',
        ],
    ];

    public const EXPAND_MODES = [
        'none' => 'ไม่แตก (ตรงตัว)',
        'reverse' => 'กลับ (2 ตัว)',
        '6_doors' => '6 ประตู (3 ตัว)',
        '3_doors' => '3 ประตู (3 ตัวมีเลขซ้ำ)',
    ];

    protected $fillable = [
        'document_id',
        'number',
        'bet_type',
        'amount',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function getBetTypeLabelAttribute(): string
    {
        return self::BET_TYPES[$this->bet_type]['label'] ?? $this->bet_type;
    }

    public function getBetTypeShortAttribute(): string
    {
        return self::BET_TYPES[$this->bet_type]['short'] ?? $this->bet_type;
    }

    public function getBetTypeBadgeAttribute(): string
    {
        return self::BET_TYPES[$this->bet_type]['badge'] ?? 'bg-slate-50 text-slate-700 ring-slate-600/20';
    }

    public static function digitLengthForBetType(string $betType): int
    {
        return self::BET_TYPES[$betType]['digits'] ?? 2;
    }
}
