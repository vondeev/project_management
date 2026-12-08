<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EncryptItFlowChatMessages extends Command
{
    protected $signature = 'itflow:encrypt-chat {--batch=100 : Maximum messages to encrypt per run}';

    protected $description = 'Encrypt one resumable batch of legacy ITFlow chat messages';

    public function handle(): int
    {
        if (! app()->environment('testing') && (app()->environment('production') || DB::getDatabaseName() !== 'itflow_dev')) {
            $this->error('Backfill hanya boleh dijalankan pada database itflow_dev yang terverifikasi.');
            return self::FAILURE;
        }
        if (! Schema::hasTable('chat_messages') || ! Schema::hasColumn('chat_messages', 'is_encrypted')) {
            $this->error('Jalankan migration chat encryption flag terlebih dahulu.');
            return self::FAILURE;
        }

        $batch = (int) $this->option('batch');
        if ($batch < 1 || $batch > 1000) {
            $this->error('Batch must be between 1 and 1000.');
            return self::FAILURE;
        }

        $count = 0;
        $ids = DB::table('chat_messages')->where('is_encrypted', false)->orderBy('id')->limit($batch)->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$count): void {
                $message = DB::table('chat_messages')->where('id', $id)->lockForUpdate()->first();
                if (! $message || $message->is_encrypted) return;
                DB::table('chat_messages')->where('id', $id)->where('is_encrypted', false)
                    ->update(['body' => Crypt::encryptString($message->body), 'is_encrypted' => true]);
                $count++;
            });
        }

        $this->info("Encrypted {$count} messages. Run again until the count is 0.");
        return self::SUCCESS;
    }
}
