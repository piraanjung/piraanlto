<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Sender extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'folder_name',
        'line_user_id',
        'pattern_notes',
    ];

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function referenceDocuments(): HasMany
    {
        return $this->hasMany(Document::class)
            ->where('is_reference', true)
            ->where('status', '!=', Document::STATUS_ERROR)
            ->latest('updated_at')
            ->latest('id');
    }

    /**
     * Get the effective subfolder name under storage/app/public/lottery/Before/{folder}.
     */
    public function getEffectiveFolderAttribute(): string
    {
        $folder = trim((string) $this->folder_name);
        if ($folder !== '') {
            return $folder;
        }

        return self::sanitizeFolderName($this->name);
    }

    public static function sanitizeFolderName(string $name): string
    {
        $cleaned = preg_replace('/[\\\\\/:*?"<>|]+/u', '-', trim($name)) ?? '';
        $cleaned = trim($cleaned, " .-_\t\n\r");
        if ($cleaned === '' || $cleaned === '..') {
            return 'sender-' . Str::lower(Str::random(6));
        }

        return $cleaned;
    }

    /**
     * Find a sender matching a subfolder name (checking folder_name first, then exact name).
     */
    public static function findByFolder(string $folder): ?self
    {
        return self::query()
            ->where('folder_name', $folder)
            ->orWhere('name', $folder)
            ->first();
    }

    /**
     * Fetch up to $limit reference documents whose image files actually exist in Complete/.
     *
     * @return Collection<int, Document>
     */
    public function usableReferences(int $limit = 3): Collection
    {
        return $this->referenceDocuments()
            ->limit($limit + 5)
            ->get()
            ->filter(fn (Document $doc): bool => $doc->has_complete_image)
            ->take($limit)
            ->values();
    }
}
