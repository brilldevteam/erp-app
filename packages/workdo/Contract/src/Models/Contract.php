<?php

namespace Workdo\Contract\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\User;
use Workdo\Contract\Models\ContractType;
use Workdo\Contract\Models\ContractAttachment;
use Workdo\Contract\Models\ContractComment;
use Workdo\Contract\Models\ContractNote;
use Workdo\Contract\Models\ContractRenewal;
use Workdo\Contract\Models\ContractSignature;

class Contract extends Model
{
    use HasFactory;

    protected $appends = [
        'remaining_balance',
    ];

    protected $fillable = [
        'subject',
        'scope_of_work',
        'user_id',
        'value',
        'amount_paid',
        'type_id',
        'start_date',
        'end_date',
        'description',
        'status',
        'source_type',
        'contract_number',
        'template_number',
        'creator_id',
        'created_by',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($contract) {
            if (empty($contract->source_type)) {
                $contract->source_type = 'contract';
            }

            if ($contract->source_type === 'template' && empty($contract->template_number)) {
                $contract->template_number = self::generateNumber('template', $contract->created_by);
            } elseif ($contract->source_type === 'contract' && empty($contract->contract_number)) {
                $contract->contract_number = self::generateNumber('contract', $contract->created_by);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'value' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'type_id' => 'integer',
            'start_date' => 'date:Y-m-d', // plain date: a UTC time sent back by the page moved it one day
            'end_date' => 'date:Y-m-d',
            'status' => 'string'
        ];
    }

    /** Contracts the signed-in user may see: all of the company's, or only the ones assigned to or made by them. */
    public function scopeVisible($query)
    {
        return $query->where('source_type', 'contract')
            ->where('created_by', creatorId())
            ->where(function ($q) {
                if (auth()->user()->can('manage-any-contracts')) {
                    return;
                }
                if (auth()->user()->can('manage-own-contracts')) {
                    $q->where('user_id', auth()->id())->orWhere('creator_id', auth()->id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });
    }

    /** Contract templates the signed-in user may see, with the same any/own rule. */
    public function scopeVisibleTemplates($query)
    {
        return $query->where('source_type', 'template')
            ->where('created_by', creatorId())
            ->where(function ($q) {
                if (auth()->user()->can('manage-any-contract-templates')) {
                    return;
                }
                if (auth()->user()->can('manage-own-contract-templates')) {
                    $q->where('user_id', auth()->id())->orWhere('creator_id', auth()->id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function contractType()
    {
        return $this->belongsTo(ContractType::class, 'type_id');
    }

    public function attachments()
    {
        return $this->hasMany(ContractAttachment::class);
    }

    public function comments()
    {
        return $this->hasMany(ContractComment::class)->with('user:id,name,avatar')->latest();
    }

    public function notes()
    {
        return $this->hasMany(ContractNote::class)->with('user:id,name,avatar')->latest();
    }

    public function renewals()
    {
        return $this->hasMany(ContractRenewal::class)->with('creator:id,name,avatar')->latest();
    }

    public function signatures()
    {
        return $this->hasMany(ContractSignature::class)->with('user:id,name,avatar')->latest();
    }

    public function getRemainingBalanceAttribute(): float
    {
        return (float) $this->value - (float) $this->amount_paid;
    }



    public static function generateNumber($type = 'contract', $created_by): string
    {
        $prefix =  $type === 'template' ? 'CT' :  company_setting('contract_prefix', $created_by)   ??  'CON';
        $numberField = ($type === 'template') ? 'template_number' : 'contract_number';
        $lastContract = self::where('created_by', $created_by)
            ->where('source_type', $type)
            ->where($numberField, 'like', $prefix . '%')
            ->orderBy('id', 'desc')
            ->first();

        if ($lastContract) {
            $lastNumber = (int) substr($lastContract->$numberField, strlen($prefix));
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        return $prefix . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
    }
}
