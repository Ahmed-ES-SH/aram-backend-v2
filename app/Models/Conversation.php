<?php

namespace App\Models;

use App\Support\Auth\AccountAccess;
use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    protected $fillable = [
        'deleted_by',
        'participant_one_id',
        'participant_two_id',
        'participant_one_type',
        'participant_two_type',
    ];

    protected $casts = [
        'deleted_by' => 'array',
    ];

    /**
     * ConversationService stores participant types as class names, while the
     * morph map registers short aliases, so a row may hold either spelling.
     */
    public function hasParticipant(mixed $account): bool
    {
        $type = AccountAccess::type($account);
        if ($type === null) {
            return false;
        }

        $types = [$type, $account::class];

        return $this->isParticipant('one', $account->id, $types)
            || $this->isParticipant('two', $account->id, $types);
    }

    private function isParticipant(string $slot, int $id, array $types): bool
    {
        return (int) $this->{"participant_{$slot}_id"} === $id
            && in_array($this->{"participant_{$slot}_type"}, $types, true);
    }

    public function participantOne()
    {
        return $this->morphTo();
    }

    public function participantTwo()
    {
        return $this->morphTo();
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    public function lastMessage()
    {
        return $this->hasOne(Message::class)->latestOfMany(); // Laravel 8+
    }

    public function unreadMessages()
    {
        return $this->hasMany(Message::class, 'conversation_id')
            ->where('is_read', false);
    }

    // ✅ تصحيح علاقة الحظر
    public function block()
    {
        return $this->hasOne(ConversationBlock::class, 'conversation_id');
    }

    // ✅ تحسين دالة التحقق من الحظر وإرجاع بيانات الحظر
    public function getIsBlockedAttribute()
    {
        return $this->block()->exists() ? $this->block : null;
    }
}
