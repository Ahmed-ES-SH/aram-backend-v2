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
        $types = [AccountAccess::type($account), $account::class];

        return $this->isParticipant('one', $account->id, $types)
            || $this->isParticipant('two', $account->id, $types);
    }

    /**
     * The other side of the conversation for one of its participants, as an id and a short type
     * ('user' or 'organization'), or null when the account is not a participant.
     *
     * @return array{id: int, type: string}|null
     */
    public function otherParticipant(mixed $account): ?array
    {
        $types = [AccountAccess::type($account), $account::class];

        $other = match (true) {
            $this->isParticipant('one', $account->id, $types) => 'two',
            $this->isParticipant('two', $account->id, $types) => 'one',
            default => null,
        };

        if ($other === null) {
            return null;
        }

        $type = $this->{"participant_{$other}_type"};

        return [
            'id' => (int) $this->{"participant_{$other}_id"},
            'type' => in_array($type, ['organization', Organization::class], true) ? 'organization' : 'user',
        ];
    }

    /**
     * Whether an account has a conversation with the account of the given short type and id.
     */
    public static function existsBetween(mixed $account, string $otherType, int $otherId): bool
    {
        $mine = [AccountAccess::type($account), $account::class];
        $theirs = [$otherType, $otherType === 'organization' ? Organization::class : User::class];

        $pair = fn ($query, string $a, string $b, array $aTypes, array $aId, array $bTypes, array $bId) => $query
            ->whereIn("participant_{$a}_type", $aTypes)->whereIn("participant_{$a}_id", $aId)
            ->whereIn("participant_{$b}_type", $bTypes)->whereIn("participant_{$b}_id", $bId);

        return static::query()
            ->where(fn ($q) => $pair($q, 'one', 'two', $mine, [$account->id], $theirs, [$otherId]))
            ->orWhere(fn ($q) => $pair($q, 'one', 'two', $theirs, [$otherId], $mine, [$account->id]))
            ->exists();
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
