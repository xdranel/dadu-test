<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAcademicDataEdit extends Model
{
    protected $fillable = ['student_number', 'user_id', 'before_data', 'after_data', 'note'];
    protected $casts = ['before_data' => 'array', 'after_data' => 'array'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopePaymentConfirmations(Builder $query): Builder
    {
        return $query->where('after_data->graduation_payment[0]->status', 'LUNAS')
            ->where(function (Builder $events) {
                $events->whereIn('after_data->graduation_payment_confirmation', ['explicit', 'status']);
                foreach (['manually_confirmed_at', 'explicitly_confirmed_at'] as $field) {
                    $before = 'before_data->graduation_payment[0]->'.$field;
                    $after = 'after_data->graduation_payment[0]->'.$field;
                    $events->orWhere(fn (Builder $event) => $event->whereNotNull($after)
                        ->where(fn (Builder $changed) => $changed->whereNull($before)->orWhereColumn($before, '!=', $after)));
                }
            });
    }

    public function paymentConfirmationLabel(): string
    {
        $explicitAt = $this->after_data['graduation_payment'][0]['explicitly_confirmed_at'] ?? null;
        $previousExplicitAt = $this->before_data['graduation_payment'][0]['explicitly_confirmed_at'] ?? null;
        $explicit = ($this->after_data['graduation_payment_confirmation'] ?? null) === 'explicit'
            || ($explicitAt !== null && $explicitAt !== $previousExplicitAt);

        return $explicit ? 'Konfirmasi pembayaran wisuda untuk Yudisium' : 'Status diubah ke LUNAS';
    }
}
