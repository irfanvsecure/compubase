<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Post extends Model
{
    use SoftDeletes;

    protected $fillable = ['locale', 'slug', 'title', 'excerpt', 'body', 'cover_image', 'status', 'published_at', 'author_id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    /** Posts visitors may see: published, with a publish date that has arrived. */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published')->where('published_at', '<=', now());
    }

    /** Whether the blog of this language ('en' or 'ar') has a published article. */
    public static function hasPublished(string $locale): bool
    {
        return static::published()->where('locale', $locale)->exists();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function url(): string
    {
        return url(($this->locale === 'ar' ? 'ar/' : '').'blog/'.$this->slug);
    }

    /**
     * The body, written in Markdown, as HTML. Raw HTML in the body is stripped.
     * Headings are kept to h2 and h3: the page title is the only h1, and the site uses no h4 to h6.
     */
    public function html(): string
    {
        $html = Str::markdown($this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        return preg_replace(['#<(/?)h1\b#i', '#<(/?)h[4-6]\b#i'], ['<$1h2', '<$1h3'], $html);
    }

    public function isLive(): bool
    {
        return $this->status === 'published' && $this->published_at !== null && $this->published_at->lte(now());
    }
}
