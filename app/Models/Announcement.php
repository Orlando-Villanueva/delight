<?php

namespace App\Models;

use Carbon\CarbonInterval;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Announcement extends Model
{
    use HasFactory;

    protected $attributes = [
        'is_draft' => false,
    ];

    protected $fillable = [
        'slug',
        'title',
        'content',
        'hero_image_path',
        'social_image_path',
        'is_draft',
        'is_recap_email_campaign',
        'recap_email_scheduled',
        'starts_at',
        'ends_at',
        'sent_via_email_at',
        'email_broadcast_authorized_at',
        'email_audience_finalized_at',
        'email_broadcast_completed_at',
    ];

    protected $casts = [
        'is_draft' => 'boolean',
        'is_recap_email_campaign' => 'boolean',
        'recap_email_scheduled' => 'boolean',
        'recap_email_last_run_at' => 'datetime',
        'recap_email_resume_at' => 'datetime',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'sent_via_email_at' => 'datetime',
        'email_broadcast_authorized_at' => 'datetime',
        'email_audience_finalized_at' => 'datetime',
        'email_broadcast_completed_at' => 'datetime',
    ];

    public function scopeWithoutRecapEmailCampaign(Builder $query): Builder
    {
        return $query->where('is_recap_email_campaign', false);
    }

    /**
     * Scope a query to include published announcements even if they are expired,
     * so direct URLs remain available while lists can still hide expired items.
     */
    public function scopePublished($query)
    {
        return $query->withoutRecapEmailCampaign()->where('is_draft', false)
            ->where(function ($q) {
                $q->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', now());
            });
    }

    public function isPublished(): bool
    {
        return ! $this->is_recap_email_campaign && ! $this->is_draft
            && ($this->starts_at === null || $this->starts_at->lte(now()));
    }

    /**
     * Scope a query to only include visible announcements (published and not expired).
     */
    public function scopeVisible($query)
    {
        return $this->scopePublished($query)
            ->where(function ($q) {
                $q->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', now());
            });
    }

    /**
     * Alias for visible.
     */
    public function scopeActive($query)
    {
        return $this->scopeVisible($query);
    }

    public function heroImageUrl(): ?string
    {
        if (! $this->hero_image_path) {
            return null;
        }

        return asset($this->hero_image_path);
    }

    public function socialImageUrl(): ?string
    {
        if ($this->social_image_path) {
            return asset($this->social_image_path);
        }

        return $this->heroImageUrl();
    }

    public function seoDescription(int $limit = 160): string
    {
        $plainText = once(function (): string {
            $paragraphs = preg_split('/\R{2,}/', trim($this->content)) ?: [];

            foreach ($paragraphs as $paragraph) {
                $paragraph = trim($paragraph);

                if ($paragraph === '' || str_starts_with($paragraph, '#')) {
                    continue;
                }

                $description = trim(preg_replace('/\s+/', ' ', strip_tags((string) Str::markdown($paragraph))) ?? '');

                if ($description !== '') {
                    return $description;
                }
            }

            return trim(preg_replace('/\s+/', ' ', strip_tags((string) Str::markdown($this->content))) ?? '');
        });

        return Str::limit($plainText, $limit);
    }

    /**
     * The users that have read the announcement.
     */
    public function users()
    {
        return $this->belongsToMany(User::class)
            ->withPivot('read_at')
            ->withTimestamps();
    }

    public function emailDeliveries(): HasMany
    {
        return $this->hasMany(AnnouncementEmailDelivery::class);
    }

    public function latestFailedEmailDelivery(): HasOne
    {
        return $this->hasOne(AnnouncementEmailDelivery::class)
            ->whereNotNull('failed_at')
            ->latestOfMany('failed_at');
    }

    public function latestEmailDelivery(): HasOne
    {
        return $this->hasOne(AnnouncementEmailDelivery::class)
            ->latestOfMany('updated_at');
    }

    public function emailBroadcastDurationForHumans(): ?string
    {
        if (! $this->email_audience_finalized_at || ! $this->email_broadcast_completed_at) {
            return null;
        }

        $durationSeconds = (int) round($this->email_audience_finalized_at->diffInSeconds(
            $this->email_broadcast_completed_at,
            true
        ));

        return CarbonInterval::seconds($durationSeconds)
            ->cascade()
            ->forHumans(['parts' => 2, 'short' => true]);
    }
}
