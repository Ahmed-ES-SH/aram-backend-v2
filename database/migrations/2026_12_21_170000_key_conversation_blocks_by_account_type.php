<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Blocks named both sides by user id alone, with foreign keys to users, so an
     * organization could neither block nor be blocked. Each side is now a type and an id.
     */
    public function up(): void
    {
        Schema::table('conversation_blocks', function (Blueprint $table) {
            $table->string('blocker_type', 20)->nullable()->after('conversation_id');
            $table->unsignedBigInteger('blocker_id')->nullable()->after('blocker_type');
            $table->string('blocked_type', 20)->nullable()->after('blocker_id');
            $table->unsignedBigInteger('blocked_id')->nullable()->after('blocked_type');
        });

        $this->copyOldRows();

        Schema::table('conversation_blocks', function (Blueprint $table) {
            $table->string('blocker_type', 20)->nullable(false)->change();
            $table->unsignedBigInteger('blocker_id')->nullable(false)->change();
            $table->string('blocked_type', 20)->nullable(false)->change();
            $table->unsignedBigInteger('blocked_id')->nullable(false)->change();
            $table->dropForeign(['blocked_by']);
            $table->dropForeign(['blocked_user']);
            $table->dropColumn(['blocked_by', 'blocked_user']);
            $table->unique(['conversation_id', 'blocker_type', 'blocker_id'], 'conversation_blocks_blocker_unique');
        });

        Schema::table('messages', function (Blueprint $table) {
            // Unread counts filter on is_read too, so the count reads the index alone.
            $table->index(['receiver_type', 'receiver_id', 'is_read']);
            $table->dropIndex(['receiver_type', 'receiver_id']);
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->index(['receiver_type', 'receiver_id']);
            $table->dropIndex(['receiver_type', 'receiver_id', 'is_read']);
        });

        // The old columns can only hold blocks between two users.
        DB::table('conversation_blocks')
            ->where(fn ($q) => $q->where('blocker_type', '!=', 'user')->orWhere('blocked_type', '!=', 'user'))
            ->delete();

        $needsConversationIndex = ! Schema::hasIndex('conversation_blocks', ['conversation_id']);

        Schema::table('conversation_blocks', function (Blueprint $table) use ($needsConversationIndex) {
            // MySQL dropped the foreign key's own index once the unique key could serve it.
            if ($needsConversationIndex) {
                $table->index('conversation_id');
            }
            $table->dropUnique('conversation_blocks_blocker_unique');
            $table->foreignId('blocked_by')->nullable()->after('conversation_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_user')->nullable()->after('blocked_by')->constrained('users')->cascadeOnDelete();
        });

        DB::table('conversation_blocks')->update(['blocked_by' => DB::raw('blocker_id'), 'blocked_user' => DB::raw('blocked_id')]);

        Schema::table('conversation_blocks', function (Blueprint $table) {
            $table->dropColumn(['blocker_type', 'blocker_id', 'blocked_type', 'blocked_id']);
        });
    }

    /**
     * Each side takes the type of the participant with its id. When both participants share
     * the id, or neither has it, the side stays a user, as the old foreign keys said.
     * Of two blocks by one side in one conversation, the newest is kept.
     */
    private function copyOldRows(): void
    {
        $short = fn (?string $type) => in_array($type, ['organization', 'App\\Models\\Organization'], true) ? 'organization' : 'user';

        $rows = DB::table('conversation_blocks as b')
            ->join('conversations as c', 'c.id', '=', 'b.conversation_id')
            ->select('b.id', 'b.conversation_id', 'b.blocked_by', 'b.blocked_user', 'c.participant_one_id', 'c.participant_one_type',
                'c.participant_two_id', 'c.participant_two_type')
            ->orderByDesc('b.id')
            ->get();

        $seen = [];
        foreach ($rows as $row) {
            $typeOf = function (int $id) use ($row, $short) {
                $one = (int) $row->participant_one_id === $id;
                $two = (int) $row->participant_two_id === $id;

                return match (true) {
                    $one && ! $two => $short($row->participant_one_type),
                    $two && ! $one => $short($row->participant_two_type),
                    default => 'user',
                };
            };

            $blockerType = $typeOf((int) $row->blocked_by);
            $side = "{$row->conversation_id}:{$blockerType}:{$row->blocked_by}";
            if (isset($seen[$side])) {
                DB::table('conversation_blocks')->where('id', $row->id)->delete();

                continue;
            }
            $seen[$side] = true;

            DB::table('conversation_blocks')->where('id', $row->id)->update([
                'blocker_type' => $blockerType,
                'blocker_id' => $row->blocked_by,
                'blocked_type' => $typeOf((int) $row->blocked_user),
                'blocked_id' => $row->blocked_user,
            ]);
        }
    }
};
