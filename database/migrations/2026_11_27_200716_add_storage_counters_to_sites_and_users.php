<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->unsignedBigInteger('bytes_used')->default(0);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('ticket_bytes_used')->default(0);
        });

        $this->backfillSiteBytes();
        $this->backfillTicketBytes();
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('bytes_used');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('ticket_bytes_used');
        });
    }

    private function backfillSiteBytes(): void
    {
        $disk = Storage::disk('public');

        DB::table('sites')->select('id')->orderBy('id')->chunkById(100, function ($sites) use ($disk) {
            foreach ($sites as $site) {
                $bytes = 0;

                foreach ($disk->allFiles('sites/'.$site->id) as $file) {
                    $bytes += (int) $disk->size($file);
                }

                DB::table('sites')->where('id', $site->id)->update(['bytes_used' => $bytes]);
            }
        });
    }

    private function backfillTicketBytes(): void
    {
        $totals = DB::table('ticket_attachments')
            ->join('tickets', 'tickets.id', '=', 'ticket_attachments.ticket_id')
            ->selectRaw('tickets.user_id, SUM(ticket_attachments.size) as total')
            ->groupBy('tickets.user_id')
            ->pluck('total', 'user_id');

        foreach ($totals as $userId => $total) {
            DB::table('users')->where('id', $userId)->update(['ticket_bytes_used' => (int) $total]);
        }
    }
};
