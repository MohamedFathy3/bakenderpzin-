<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Offer extends BaseModel
{
    protected $guarded = ['id'];

    protected $casts = [
        'active'         => 'boolean',
        'discount_value' => 'float',
        'min_quantity'   => 'integer',
        'min_usage'      => 'integer',   // الحد الأقصى لعدد مرات الاستخدام (null = غير محدود)
        'current_uses'   => 'integer',
    ];

    public function products()
    {
        return $this->belongsToMany(Product::class);
    }

    /* ---------------------------------------------------------------
     |  Scopes
     * ------------------------------------------------------------- */

    /**
     * العروض اللي شغالة "دلوقتي":
     *  - active = true
     *  - الوقت الحالي بين (start_date + start_time) و (end_date + end_time)
     *  - لسه ما وصلتش للحد الأقصى للاستخدام
     *
     * ملحوظة: التواريخ/الأوقات بتتخزن بتوقيت المتجر، فلازم config/app.php 'timezone'
     * يكون توقيت المتجر.
     */
    public function scopeRunning(Builder $query): Builder
    {
        $now = now()->format('Y-m-d H:i:s');

        return $query
            ->where('active', true)
            ->where(function (Builder $q) use ($now) {
                $q->whereNull('start_date')
                  ->orWhereRaw("TIMESTAMP(start_date, COALESCE(start_time, '00:00:00')) <= ?", [$now]);
            })
            ->where(function (Builder $q) use ($now) {
                $q->whereNull('end_date')
                  // +59 ثانية: العرض اللي بينتهي 23:59 يفضل شغال لحد آخر الدقيقة
                  ->orWhereRaw("DATE_ADD(TIMESTAMP(end_date, COALESCE(end_time, '23:59:00')), INTERVAL 59 SECOND) >= ?", [$now]);
            })
            ->where(function (Builder $q) {
                $q->whereNull('min_usage')
                  ->orWhereColumn('current_uses', '<', 'min_usage');
            });
    }

    /* ---------------------------------------------------------------
     |  Helpers
     * ------------------------------------------------------------- */

    public function startsAt(): ?Carbon
    {
        return $this->start_date
            ? Carbon::parse(Carbon::parse($this->start_date)->format('Y-m-d') . ' ' . ($this->start_time ?: '00:00:00'))
            : null;
    }

    public function endsAt(): ?Carbon
    {
        return $this->end_date
            ? Carbon::parse(Carbon::parse($this->end_date)->format('Y-m-d') . ' ' . ($this->end_time ?: '23:59:00'))->endOfMinute()
            : null;
    }

    /**
     * خصم الوحدة الواحدة (بالمبلغ) لسعر وكمية معينين.
     * - percentage: نسبة من سعر الوحدة
     * - fixed: مبلغ ثابت لكل وحدة (بحد أقصى سعر الوحدة)
     * بيرجع 0 لو الكمية أقل من الحد الأدنى للعرض.
     */
    public function unitDiscount(float $price, int $quantity): float
    {
        if ($price <= 0 || $quantity < max(1, (int) $this->min_quantity)) {
            return 0.0;
        }

        $value = (float) $this->discount_value;

        $discount = $this->discount_type === 'percentage'
            ? $price * min(100.0, $value) / 100
            : min($price, $value);

        return round($discount, 2);
    }
}