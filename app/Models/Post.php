<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    protected $fillable = ['title', 'topic', 'excerpt', 'body', 'alt'];

    protected $casts = ['published_at' => 'datetime'];

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('published_at', '<=', now())->latest('published_at')->latest('id');
    }

    public function link(): string
    {
        return route('article', $this->slug);
    }

    public function image(): string
    {
        if (! $this->cover) {
            return asset('ride.webp');
        }

        return str_starts_with($this->cover, 'images/') ? route('cover', basename($this->cover)) : asset($this->cover);
    }

    public function minutes(): int
    {
        return max(1, (int) ceil(str_word_count($this->body) / 210));
    }
}
