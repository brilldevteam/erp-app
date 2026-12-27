<?php

namespace Workdo\Assets\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Asset extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'purchase_date',
        'supported_date',
        'serial_code',
        'quantity',
        'unit_price',
        'purchase_cost',
        'warranty_period',
        'location',
        'location_id',
        'description',
        'image',
        'category_id',
        'vendor_id',
        'cost_centre_id',
        'purchase_voucher_no',
        'creator_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'supported_date' => 'date',
            'unit_price' => 'decimal:2',
            'purchase_cost' => 'decimal:2',
            'image' => 'string'
        ];
    }



    public function category()
    {
        return $this->belongsTo(AssetsCategory::class);
    }

    public function assignments()
    {
        return $this->hasMany(AssetAssignment::class);
    }

    public function disposals()
    {
        return $this->hasMany(AssetDisposal::class);
    }

    /** The disposal that counts now; none while the asset is in use. */
    public function activeDisposal()
    {
        return $this->hasOne(AssetDisposal::class, 'active_asset_id');
    }

    public function maintenance()
    {
        return $this->hasMany(AssetMaintenance::class);
    }

    // Supplier of the asset: a vendor of the same company (Account module).
    public function vendor()
    {
        return $this->belongsTo(\Workdo\Account\Models\Vendor::class, 'vendor_id');
    }

    public function location()
    {
        return $this->belongsTo(AssetLocation::class, 'location_id');
    }
}
