<?php

use App\Models\MarketingLeadSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * A chat is matched to its source by the message it opens with, not by a code.
     *
     * "… #KG6EB3" at the end of a message looked like something to be wary of, so
     * each source now has a sentence of its own. `message_key` is that sentence
     * with case and punctuation removed; it is what an incoming message is
     * compared with, and it is unique within an organisation.
     */
    public function up(): void
    {
        Schema::table('marketing_lead_sources', function (Blueprint $table) {
            $table->string('message_key', 200)->nullable()->after('prefilled_message');
        });

        $taken = [];

        foreach (DB::table('marketing_lead_sources')->orderBy('id')->get() as $source) {
            $message = $source->prefilled_message ?: "Hi, I saw {$source->name} and would like to know more.";
            $key = MarketingLeadSource::messageKey($message);

            /* Sources used to be told apart by code, so two may share a sentence. */
            if (isset($taken[$source->organization_id][$key])) {
                $message = Str::limit($message, 160, '')." (ref {$source->id})";
                $key = MarketingLeadSource::messageKey($message);
            }

            $taken[$source->organization_id][$key] = true;

            DB::table('marketing_lead_sources')->where('id', $source->id)->update([
                'prefilled_message' => $message,
                'message_key' => $key,
            ]);
        }

        Schema::table('marketing_lead_sources', function (Blueprint $table) {
            $table->unique(['organization_id', 'message_key']);
        });

        Schema::table('marketing_lead_sources', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'code']);
        });

        Schema::table('marketing_lead_sources', function (Blueprint $table) {
            $table->dropColumn('code');
        });
    }

    public function down(): void
    {
        Schema::table('marketing_lead_sources', function (Blueprint $table) {
            $table->string('code', 16)->nullable()->after('channel');
        });

        foreach (DB::table('marketing_lead_sources')->pluck('id') as $id) {
            DB::table('marketing_lead_sources')->where('id', $id)->update(['code' => 'SRC'.$id]);
        }

        Schema::table('marketing_lead_sources', function (Blueprint $table) {
            $table->unique(['organization_id', 'code']);
        });

        Schema::table('marketing_lead_sources', function (Blueprint $table) {
            $table->dropUnique(['organization_id', 'message_key']);
        });

        Schema::table('marketing_lead_sources', function (Blueprint $table) {
            $table->dropColumn('message_key');
        });
    }
};
