<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A guided tour, platform-wide and editable from the back office. */
class ProductTour extends Model
{
    protected $fillable = ['key', 'title', 'roles', 'route', 'steps', 'version'];

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    protected function casts(): array
    {
        return ['roles' => 'array', 'steps' => 'array'];
    }

    /** Steps in the given language ('en' or 'pcm', falling back to English). */
    public function stepsFor(string $lang): array
    {
        return collect($this->steps)->map(fn ($s) => [
            'element' => $s['element'] ?? null,
            'title' => $s['title'] ?? '',
            'text' => is_array($s['text'] ?? null) ? ($s['text'][$lang] ?? $s['text']['en'] ?? '') : ($s['text'] ?? ''),
        ])->all();
    }
}
