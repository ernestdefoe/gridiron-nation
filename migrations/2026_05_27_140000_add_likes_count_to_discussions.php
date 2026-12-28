<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

/**
 * Add `discussions.likes_count` — a running total of likes across every
 * post in a discussion. Mirrors how core stores `comment_count` and
 * `participant_count` on the same row so list-payload aggregates don't
 * need a JOIN at read time.
 *
 * Kept in sync by `Listener\SyncDiscussionLikesCount` which listens for
 * flarum/likes' `PostWasLiked` / `PostWasUnliked` events. The listener
 * (and this column) is only useful when flarum/likes is installed —
 * extend.php gates the wiring on `class_exists(PostWasLiked::class)` so
 * the column sits dormant (just defaults to 0) when likes isn't enabled.
 *
 * The `up` callback backfills existing discussions in one SQL statement
 * — a JOIN against `post_likes` summed per discussion. Guards on the
 * `post_likes` table existing (it does iff flarum/likes is installed).
 *
 * Why a column on `discussions` and not a companion table: this is the
 * same denormalised-counter pattern core uses (comment_count,
 * participant_count) and flarum/sticky / flarum/lock use (is_sticky,
 * is_locked). A companion table would put a JOIN or an extra query on
 * every discussion-list request, which is what the counter avoids. The
 * backfill is a single UPDATE run once at install time.
 * Raw Schema Builder (not Migration::addColumns) because of the backfill
 * and the hasColumn guard.
 *
 * Idempotent: `hasColumn` guard so re-running on an already-migrated DB
 * is a no-op. `down` drops the column if it exists.
 */
return [
    'up' => function (Builder $schema) {
        if (! $schema->hasColumn('discussions', 'likes_count')) {
            $schema->table('discussions', function (Blueprint $table) {
                $table->unsignedInteger('likes_count')->default(0);
            });
        }

        $db = $schema->getConnection();
        if ($schema->hasTable('post_likes')) {
            // Backfill from existing likes. Subquery sum keeps it to one
            // statement instead of N+1.
            /*
             * 🚨 statement() is raw SQL — the schema builder above prefixes its
             * own table names, this does not. Left unprefixed the migration
             * aborted on "Table 'discussions' doesn't exist" on any forum with a
             * table prefix, which means the extension could not be installed
             * there at all. getTablePrefix() is '' when no prefix is set.
             *
             * 🚨 "AS" before the updated table's alias: MySQL, MariaDB and
             * PostgreSQL do without it, SQLite calls that a syntax error, and
             * the theme could not be enabled there.
             */
            $p = $db->getTablePrefix();

            $db->statement(
                "UPDATE {$p}discussions AS d
                 SET likes_count = (
                     SELECT COUNT(*) FROM {$p}post_likes pl
                     INNER JOIN {$p}posts p ON p.id = pl.post_id
                     WHERE p.discussion_id = d.id
                 )"
            );
        }
    },

    'down' => function (Builder $schema) {
        if ($schema->hasColumn('discussions', 'likes_count')) {
            $schema->table('discussions', function (Blueprint $table) {
                $table->dropColumn('likes_count');
            });
        }
    },
];
