<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    use HasFactory;

    public const STATUS_PENDING_REVIEW = 'pending_review';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_ERROR = 'error';

    public const STATUSES = [
        self::STATUS_PENDING_REVIEW => [
            'label' => 'รอตรวจสอบ',
            'badge' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            'dot' => 'bg-amber-500',
        ],
        self::STATUS_VERIFIED => [
            'label' => 'ยืนยันแล้ว',
            'badge' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            'dot' => 'bg-emerald-500',
        ],
        self::STATUS_ERROR => [
            'label' => 'ผิดพลาด',
            'badge' => 'bg-rose-50 text-rose-700 ring-rose-600/20',
            'dot' => 'bg-rose-500',
        ],
    ];

    public const SOURCE_LABELS = [
        'line_group' => ['label' => 'LINE กลุ่ม', 'badge' => 'bg-green-50 text-green-700 ring-green-600/20'],
        'line_personal' => ['label' => 'LINE ส่วนตัว', 'badge' => 'bg-lime-50 text-lime-700 ring-lime-600/20'],
        'upload' => ['label' => 'อัปโหลดเว็บ', 'badge' => 'bg-slate-100 text-slate-700 ring-slate-500/20'],
        'folder' => ['label' => 'โฟลเดอร์ Before', 'badge' => 'bg-slate-100 text-slate-700 ring-slate-500/20'],
    ];

    protected $fillable = [
        'sender_id',
        'file_name',
        'original_name',
        'source_type',
        'raw_ai_json',
        'reference_json',
        'status',
        'is_reference',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'raw_ai_json' => 'array',
            'reference_json' => 'array',
            'is_reference' => 'boolean',
            'processed_at' => 'datetime',
        ];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(Sender::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LotteryEntry::class);
    }

    /**
     * Build the clean JSON payload used as a few-shot answer for Gemini OCR.
     *
     * Prefers explicit reference_json (so operators can keep expand_mode flags intact),
     * falling back to raw_ai_json['items'].
     *
     * @return array{items: array<int, array<string, mixed>>}
     */
    public function getFewShotPayloadAttribute(): array
    {
        $source = is_array($this->reference_json) && isset($this->reference_json['items'])
            ? $this->reference_json['items']
            : (is_array($this->raw_ai_json) && isset($this->raw_ai_json['items']) ? $this->raw_ai_json['items'] : []);

        $cleanItems = [];
        foreach ($source as $item) {
            if (!is_array($item)) {
                continue;
            }
            $cleanItems[] = [
                'raw_text' => (string) ($item['raw_text'] ?? ''),
                'number' => (string) ($item['number'] ?? ''),
                'bet_type' => (string) ($item['bet_type'] ?? '2_top'),
                'amount' => (int) ($item['amount'] ?? 0),
                'expand_mode' => (string) ($item['expand_mode'] ?? 'none'),
                'confidence' => 'high',
            ];
        }

        return ['items' => $cleanItems];
    }

    /**
     * Count AI-reported items with low or medium confidence.
     */
    public function getLowConfidenceCountAttribute(): int
    {
        $items = $this->raw_ai_json['items'] ?? [];
        if (!is_array($items)) {
            return 0;
        }

        $count = 0;
        foreach ($items as $item) {
            $conf = strtolower((string) ($item['confidence'] ?? 'high'));
            if (in_array($conf, ['low', 'medium'], true)) {
                $count++;
            }
        }

        return $count;
    }

    public function getImageUrlAttribute(): string
    {
        if ($this->status === self::STATUS_ERROR) {
            if (is_file(storage_path('app/public/lottery/Complete/' . $this->file_name))) {
                return asset('storage/lottery/Complete/' . $this->file_name);
            }
            if (is_file(storage_path('app/public/lottery/Failed/' . $this->file_name))) {
                return asset('storage/lottery/Failed/' . $this->file_name);
            }
            if (is_file(storage_path('app/public/lottery/Middle/' . $this->file_name))) {
                return asset('storage/lottery/Middle/' . $this->file_name);
            }

            return route('queue.preview', ['filename' => $this->original_name]);
        }

        return asset('storage/lottery/Complete/' . $this->file_name);
    }

    public function getSourceLabelAttribute(): ?string
    {
        if (!$this->source_type) {
            return null;
        }

        return self::SOURCE_LABELS[$this->source_type]['label'] ?? $this->source_type;
    }

    public function getSourceBadgeAttribute(): string
    {
        return self::SOURCE_LABELS[$this->source_type]['badge'] ?? 'bg-slate-100 text-slate-600 ring-slate-400/20';
    }

    public function getHasCompleteImageAttribute(): bool
    {
        return is_file(storage_path('app/public/lottery/Complete/' . $this->file_name));
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status]['label'] ?? $this->status;
    }

    public function getStatusBadgeAttribute(): string
    {
        return self::STATUSES[$this->status]['badge'] ?? 'bg-slate-50 text-slate-700 ring-slate-600/20';
    }

    public function getStatusDotAttribute(): string
    {
        return self::STATUSES[$this->status]['dot'] ?? 'bg-slate-400';
    }

    public function getTotalAmountAttribute(): int
    {
        if (array_key_exists('entries_sum_amount', $this->attributes)) {
            return (int) ($this->attributes['entries_sum_amount'] ?? 0);
        }

        if ($this->relationLoaded('entries')) {
            return (int) $this->entries->sum('amount');
        }

        return (int) $this->entries()->sum('amount');
    }
}
