<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FulfillmentType;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['order_number', 'channel', 'fulfillment', 'status', 'branch_id', 'customer_id', 'table_id', 'salesperson_id', 'rider_id', 'customer_name', 'customer_phone', 'delivery_address', 'token_number', 'subtotal_minor', 'tax_minor', 'service_charge_minor', 'discount_minor', 'delivery_fee_minor', 'total_minor', 'promo_code', 'idempotency_key', 'scheduled_for', 'special_note', 'accepted_at', 'ready_at', 'delivered_at', 'cancelled_at', 'cancel_reason'];

    protected $casts = [
        'channel' => OrderChannel::class,
        'fulfillment' => FulfillmentType::class,
        'status' => OrderStatus::class,
        'scheduled_for' => 'datetime', 'accepted_at' => 'datetime', 'ready_at' => 'datetime',
        'delivered_at' => 'datetime', 'cancelled_at' => 'datetime',
    ];

    /**
     * Non-persisted transition context, set by OrderStateMachine before
     * saving so the OrderObserver (the single writer of
     * order_status_history) can record the actor and note. Plain PHP
     * properties — never attributes, so save() never tries to write
     * them as columns.
     */
    public ?int $transitionChangedBy = null;

    public ?string $transitionNote = null;

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'salesperson_id');
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('created_at');
    }

    public function promoRedemptions(): HasMany
    {
        return $this->hasMany(PromoRedemption::class);
    }

    public function scopeForBranch($query, int $branchId)
    {
        return $query->where('branch_id', $branchId);
    }

    /** Deliveries assigned to one rider — the only orders a rider sees. */
    public function scopeForRider($query, int $riderId)
    {
        return $query->where('rider_id', $riderId);
    }

    public function scopeByChannel($query, OrderChannel $channel)
    {
        return $query->where('channel', $channel);
    }

    public function scopeToday($query)
    {
        return $query->whereDate('created_at', today(config('predictchain.timezone')));
    }

    public function scopeOpen($query)
    {
        return $query->whereNotIn('status', [OrderStatus::Delivered, OrderStatus::Cancelled, OrderStatus::Refunded, OrderStatus::Closed, OrderStatus::Voided]);
    }

    public function totalInRupees(): float
    {
        return $this->total_minor / 100;
    }

    public function isCancellable(): bool
    {
        return ! in_array($this->status, [OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::OutForDelivery, OrderStatus::Delivered, OrderStatus::Served, OrderStatus::Paid, OrderStatus::Closed, OrderStatus::Cancelled, OrderStatus::Refunded, OrderStatus::Voided], true);
    }
}
