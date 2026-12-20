<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Content extends Model
{
    protected $table = 'contents';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['translations' => 'array', 'details' => 'array', 'approved' => 'boolean', 'published_at' => 'datetime', 'price_minor' => 'integer'];
    }

    public function localized(?string $locale = null): array
    {
        return $this->translations[$locale ?? app()->getLocale()] ?? $this->translations['fr'] ?? [];
    }

    public function title(): string
    {
        return $this->localized()['title'] ?? $this->slug;
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published')->where('approved', true);
    }
}
