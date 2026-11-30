<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServicePage extends Model
{
    use SoftDeletes;

    protected $table = 'service_pages';

    protected $fillable = [
        'src_url',
        'title',
        'slug',
        'description',
        'price',
        'duration',
        'image',
        'features',
        'category_id',
        'category_name',
        'category_color',
        'created_by',
        'updated_by',
        'status',
    ];

    protected $casts = [
        'features' => 'array',
    ];

    // Relations
    public function scopeWithStartingPrice(Builder $query): Builder
    {
        return $query->addSelect(['starting_price' => Service::query()
            ->selectRaw('MIN(services.price)')
            ->published()
            ->where('price', '>=', 0)
            ->where(function ($match) {
                $match->whereRaw('LOWER(TRIM(services.title)) = LOWER(TRIM(service_pages.title))')
                    ->orWhere(function ($slug) {
                        $slug->whereNotNull('service_pages.slug')->where('service_pages.slug', '!=', '')
                            ->whereColumn('services.slug', 'service_pages.slug');
                    });
            })
            ->whereIn('services.created_by', Salon::publiclyVisible()->where('show_price', true)->select('salons.created_by'))]);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
