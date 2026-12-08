<?php

namespace Workdo\SuggestionBox\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Workdo\SuggestionBox\Models\SuggestionCategory;
use Workdo\SuggestionBox\Models\SuggestionVote;
use Workdo\SuggestionBox\Models\SuggestionView;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class Suggestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'category_id', 
        'description',
        'is_anonymous',
        'status',
        'admin_response',
        'votes_count',
        'views_count',
        'responded_at',
        'user_id',
        'responded_by',
        'creator_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'category_id'  => 'integer',
            'is_anonymous' => 'boolean',
            'status'       => 'string',
            'votes_count'  => 'integer',
            'views_count'  => 'integer',
            'responded_at' => 'datetime',
        ];
    }

    /** Admins see every suggestion of the company; the others their own and those already taken up. */
    public function scopeVisibleToMe($query)
    {
        $query->where('created_by', creatorId());

        if (self::iSeeAll()) {
            return $query;
        }
        if (!Auth::user()->can('manage-own-suggestions')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(fn($q) => $q->where('user_id', Auth::id())->orWhereNotIn('status', ['new', 'rejected']));
    }

    public function isVisibleToMe(): bool
    {
        return self::visibleToMe()->whereKey($this->getKey())->exists();
    }

    private static function iSeeAll(): bool
    {
        return Auth::user()->can('manage-any-suggestions') || Auth::user()->can('manage-admin-dashboard');
    }

    /** The author of an anonymous suggestion must never reach the browser, not even for admins. */
    public function hideAuthor(): self
    {
        if ($this->is_anonymous) {
            $this->unsetRelation('user')->makeHidden('user_id');
        }

        return $this->makeHidden('creator_id');
    }

    public function category()
    {
        return $this->belongsTo(SuggestionCategory::class, 'category_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function respondedBy()
    {
        return $this->belongsTo(User::class, 'responded_by');
    }

    public function votes()
    {
        return $this->hasMany(SuggestionVote::class, 'suggestion_id');
    }
    
    public function views()
    {
        return $this->hasMany(SuggestionView::class, 'suggestion_id');
    }
}