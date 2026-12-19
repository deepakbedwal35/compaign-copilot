<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->timestamps();
            $table->index(['user_id', 'brand_id', 'updated_at']);
        });
        Schema::table('chat_turns', function (Blueprint $table) {
            $table->foreignId('conversation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['conversation_id', 'id']);
        });

        $groups = DB::table('chat_turns')->select('user_id', 'brand_id')
            ->selectRaw('min(created_at) as first_at, max(updated_at) as last_at')
            ->groupBy('user_id', 'brand_id')->get();
        foreach ($groups as $group) {
            $owner = ['user_id' => $group->user_id, 'brand_id' => $group->brand_id];
            $id = DB::table('conversations')->insertGetId($owner + [
                'title' => 'Previous conversation', 'created_at' => $group->first_at, 'updated_at' => $group->last_at,
            ]);
            DB::table('chat_turns')->where($owner)->update(['conversation_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('chat_turns', function (Blueprint $table) {
            $table->dropIndex(['conversation_id', 'id']);
            $table->dropConstrainedForeignId('conversation_id');
        });
        Schema::dropIfExists('conversations');
    }
};
