<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('app:create-admin', function () {
    if (User::admins()->where('status', 'active')->exists()) {
        $this->error('An active administrator already exists. Ask an administrator to create additional accounts.');

        return 1;
    }

    $name = trim((string) $this->ask('Administrator full name'));
    $email = strtolower(trim((string) $this->ask('Administrator email')));
    $password = (string) $this->secret('Administrator password (at least 12 characters)');
    $confirmation = (string) $this->secret('Confirm administrator password');

    $validator = Validator::make([
        'name' => $name,
        'email' => $email,
        'password' => $password,
    ], [
        'name' => ['required', 'string', 'max:120'],
        'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        'password' => ['required', 'string', 'min:12'],
    ]);

    if ($validator->fails() || $password !== $confirmation) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }
        if ($password !== $confirmation) {
            $this->error('The password confirmation does not match.');
        }

        return 1;
    }

    [$firstName, $lastName] = array_pad(explode(' ', $name, 2), 2, '');

    DB::transaction(function () use ($firstName, $lastName, $email, $password): void {
        User::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'role' => 'admin',
            'password' => $password,
            'status' => 'active',
        ]);
    });

    $this->info("Administrator account created for {$email}.");
    $this->comment('The password was not displayed. Store it in your password manager.');

    return 0;
})->purpose('Create the first administrator with a private password');

/*
 * Report photos used to be stored on the PUBLIC disk (reachable at /storage/reports/...).
 * They are now private and served through GET /api/reports/{id}/photo. Run this once after
 * upgrading to move existing files: storage/app/public/reports -> storage/app/private/reports.
 * Each file is copied, verified, and only then removed from the public disk.
 */
Artisan::command('reports:privatize-photos {--dry-run : Show what would be moved without changing anything}', function () {
    $public = Storage::disk('public');
    $private = Storage::disk('local');
    $dryRun = (bool) $this->option('dry-run');
    $counts = ['moved' => 0, 'already_private' => 0, 'missing' => 0, 'skipped' => 0];
    $command = $this;

    DB::table('reports')->whereNotNull('photo_path')->orderBy('id')->chunkById(100, function ($rows) use ($public, $private, $dryRun, &$counts, $command) {
        foreach ($rows as $row) {
            $path = (string) $row->photo_path;

            if (! str_starts_with($path, 'reports/') || str_contains($path, '..')) {
                $command->warn("Report {$row->id}: unexpected photo path, skipped.");
                $counts['skipped']++;

                continue;
            }

            if (! $public->exists($path)) {
                $private->exists($path) ? $counts['already_private']++ : $counts['missing']++;
                if (! $private->exists($path)) {
                    $command->warn("Report {$row->id}: file {$path} not found on either disk.");
                }

                continue;
            }

            if ($dryRun) {
                $command->line("Would move {$path} (report {$row->id})");
                $counts['moved']++;

                continue;
            }

            if (! $private->exists($path)) {
                $private->writeStream($path, $public->readStream($path));
            }

            if ($private->exists($path) && $private->size($path) === $public->size($path)) {
                $public->delete($path);
                $counts['moved']++;
            } else {
                $command->error("Report {$row->id}: copy of {$path} could not be verified; the public file was kept.");
                $counts['skipped']++;
            }
        }
    });

    $this->info(($dryRun ? '[dry run] ' : '')."moved: {$counts['moved']}, already private: {$counts['already_private']}, missing: {$counts['missing']}, skipped: {$counts['skipped']}");
})->purpose('Move existing report photos from public storage to private storage');

/*
 * Database backup command.
 *
 * Creates an encrypted, dated mysqldump in the `backups` storage disk
 * (storage/app/backups/ by default — outside the web root).
 *
 * Encryption uses AES-256-CBC with a key read from BACKUP_ENCRYPTION_KEY.
 * The encrypted file keeps a 16-byte IV prepended to the ciphertext so it
 * is self-contained and can be decrypted without a separate IV file.
 *
 * Old backups are pruned after BACKUP_RETENTION_DAYS (default 30).
 *
 * Usage:
 *   php artisan db:backup                   # run a backup now
 *   php artisan db:backup --dry-run         # validate config without writing
 *   php artisan db:backup --decrypt=<file>  # decrypt a named backup file
 */
Artisan::command(
    'db:backup {--dry-run : Validate config and show what would be created without writing} {--decrypt= : Decrypt the named backup file and write the SQL alongside it}',
    function () {
        $dryRun = (bool) $this->option('dry-run');
        $decryptTarget = $this->option('decrypt');

        // ── DECRYPT MODE ──────────────────────────────────────────────────
        if ($decryptTarget) {
            $key = (string) env('BACKUP_ENCRYPTION_KEY', '');
            if (strlen($key) !== 32) {
                $this->error('BACKUP_ENCRYPTION_KEY must be exactly 32 characters.');

                return 1;
            }
            $disk = Storage::disk('backups');
            if (! $disk->exists((string) $decryptTarget)) {
                $this->error("File not found on backups disk: {$decryptTarget}");

                return 1;
            }
            $raw = $disk->get((string) $decryptTarget);
            if ($raw === null || strlen($raw) < 16) {
                $this->error('Backup file is empty or too short to contain an IV.');

                return 1;
            }
            $iv = substr($raw, 0, 16);
            $ciphertext = substr($raw, 16);
            $sql = openssl_decrypt($ciphertext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
            if ($sql === false) {
                $this->error('Decryption failed — wrong key or corrupted file.');

                return 1;
            }
            $outFile = preg_replace('/\.enc$/', '', (string) $decryptTarget).'.sql';
            $disk->put($outFile, $sql);
            $this->info("Decrypted to: {$outFile}");
            $this->comment('Import with: mysql -u <user> -p <database> < /path/to/'.$outFile);

            return 0;
        }

        // ── BACKUP MODE ───────────────────────────────────────────────────
        $key = (string) env('BACKUP_ENCRYPTION_KEY', '');
        if (strlen($key) !== 32) {
            $this->error('BACKUP_ENCRYPTION_KEY is not set or is not exactly 32 characters. Generate one with: php artisan tinker --execute "echo \Illuminate\Support\Str::random(32);"');

            return 1;
        }

        $connection = config('database.default');
        $dbConfig = config("database.connections.{$connection}");

        if ($dbConfig['driver'] !== 'mysql') {
            $this->error("db:backup only supports MySQL. Current driver: {$dbConfig['driver']}");

            return 1;
        }

        $host = (string) ($dbConfig['host'] ?? '127.0.0.1');
        $port = (string) ($dbConfig['port'] ?? '3306');
        $database = (string) ($dbConfig['database'] ?? '');
        $username = (string) ($dbConfig['username'] ?? '');
        $password = (string) ($dbConfig['password'] ?? '');

        if ($database === '' || $username === '') {
            $this->error('Database name and username must be set in the database configuration.');

            return 1;
        }

        $mysqldump = (string) env('MYSQLDUMP_PATH', 'mysqldump');
        $timestamp = now()->format('Ymd_His');
        $filename = "smartwaste_{$timestamp}.sql.enc";
        $retention = (int) env('BACKUP_RETENTION_DAYS', 30);

        $this->info("Backup target : backups/{$filename}");
        $this->info("Database      : {$database} on {$host}:{$port}");
        $this->info("Retention     : {$retention} days");

        if ($dryRun) {
            $this->comment('[dry-run] No files written.');

            return 0;
        }

        // Build mysqldump command. Password is passed through the environment
        // variable MYSQL_PWD so it never appears in the process list.
        $args = [
            '--host='.escapeshellarg($host),
            '--port='.escapeshellarg($port),
            '--user='.escapeshellarg($username),
            '--single-transaction',
            '--routines',
            '--triggers',
            '--default-character-set=utf8mb4',
            escapeshellarg($database),
        ];

        // MYSQL_PWD is intentionally set only for the duration of this subprocess.
        // It is never written to disk or logged.
        $envPrefix = $password !== '' ? 'MYSQL_PWD='.escapeshellarg($password).' ' : '';
        $command = $envPrefix.escapeshellcmd($mysqldump).' '.implode(' ', $args);

        $sqlOutput = '';
        $exitCode = 0;
        exec($command.' 2>&1', $lines, $exitCode);

        if ($exitCode !== 0) {
            $errorOutput = implode("\n", $lines);
            Log::error('db:backup: mysqldump failed.', [
                'exit_code' => $exitCode,
                'output' => $errorOutput,
            ]);
            $this->error("mysqldump exited with code {$exitCode}. Check the application log for details.");

            return 1;
        }

        $sqlOutput = implode("\n", $lines);

        if (strlen($sqlOutput) < 512) {
            Log::error('db:backup: mysqldump output is suspiciously small.', ['bytes' => strlen($sqlOutput)]);
            $this->error('mysqldump output is too small to be a valid dump. Aborting.');

            return 1;
        }

        // Encrypt: prepend a random 16-byte IV, then AES-256-CBC ciphertext.
        $iv = random_bytes(16);
        $ciphertext = openssl_encrypt($sqlOutput, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);

        if ($ciphertext === false) {
            $this->error('Encryption failed. Check that the OpenSSL PHP extension is installed.');

            return 1;
        }

        $disk = Storage::disk('backups');
        $disk->put($filename, $iv.$ciphertext);

        $bytes = $disk->size($filename);
        $this->info("Written: backups/{$filename} ({$bytes} bytes, encrypted)");

        Log::info('db:backup: backup completed.', [
            'file' => $filename,
            'bytes' => $bytes,
        ]);

        // ── RETENTION PRUNING ─────────────────────────────────────────────
        $cutoff = now()->subDays($retention);
        $pruned = 0;
        foreach ($disk->files() as $file) {
            if (! str_ends_with($file, '.sql.enc')) {
                continue;
            }
            $lastModified = $disk->lastModified($file);
            if ($lastModified !== false && $lastModified < $cutoff->timestamp) {
                $disk->delete($file);
                $pruned++;
            }
        }

        if ($pruned > 0) {
            $this->comment("Pruned {$pruned} backup(s) older than {$retention} days.");
            Log::info("db:backup: pruned {$pruned} old backup(s).", ['retention_days' => $retention]);
        }

        return 0;
    }
)->purpose('Create an encrypted daily database backup with automatic retention pruning');

/*
 * Housekeeping. Requires the Laravel scheduler to run (cron: * * * * * php artisan schedule:run).
 * API tokens expire after 8 hours but the rows stay in the database until pruned.
 */
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('auth:clear-resets')->daily();

/*
 * Notification retention policy.
 *
 * Read notifications are kept for NOTIFICATION_RETENTION_DAYS (default 90) and
 * unread ones for NOTIFICATION_UNREAD_RETENTION_DAYS (default 365); anything
 * older is deleted daily by the scheduler. The values can be overridden per
 * invocation with --read-days / --unread-days, and --dry-run reports the counts
 * without deleting anything.
 */
Artisan::command('notifications:prune {--read-days= : Delete read notifications older than this many days} {--unread-days= : Delete unread notifications older than this many days} {--dry-run : Report what would be deleted without deleting}', function () {
    $readDays = max(1, (int) ($this->option('read-days') ?: env('NOTIFICATION_RETENTION_DAYS', 90)));
    $unreadDays = max(1, (int) ($this->option('unread-days') ?: env('NOTIFICATION_UNREAD_RETENTION_DAYS', 365)));
    $dryRun = (bool) $this->option('dry-run');

    $pruned = 0;
    $pruneWindow = function (bool $read, int $days) use (&$pruned, $dryRun): void {
        DB::table('notifications')
            ->where('created_at', '<', now()->subDays($days)->startOfDay())
            ->when(
                $read,
                fn ($query) => $query->whereNotNull('read_at'),
                fn ($query) => $query->whereNull('read_at'),
            )
            ->orderBy('id')
            ->chunkById(500, function ($rows) use (&$pruned, $dryRun): void {
                if ($dryRun) {
                    $pruned += $rows->count();

                    return;
                }
                $pruned += DB::table('notifications')->whereIn('id', $rows->pluck('id'))->delete();
            });
    };

    $pruneWindow(true, $readDays);
    $pruneWindow(false, $unreadDays);

    $this->info(($dryRun ? '[dry run] ' : '')."pruned notifications: {$pruned} (read older than {$readDays} days, unread older than {$unreadDays} days).");
    Log::info('notifications:prune completed.', ['pruned' => $pruned, 'read_days' => $readDays, 'unread_days' => $unreadDays, 'dry_run' => $dryRun]);

    return 0;
})->purpose('Apply the notification retention policy (read and unread windows)');

/*
 * Audit-log retention policy.
 *
 * Audit rows are kept for AUDIT_LOG_RETENTION_DAYS (default 730 days ≈ two
 * years) so administrative actions remain reviewable long-term, then removed
 * daily by the scheduler. Override per invocation with --days; use --dry-run
 * to preview the count.
 */
Artisan::command('audit:prune {--days= : Delete audit rows older than this many days} {--dry-run : Report what would be deleted without deleting}', function () {
    $days = max(1, (int) ($this->option('days') ?: env('AUDIT_LOG_RETENTION_DAYS', 730)));
    $dryRun = (bool) $this->option('dry-run');

    $pruned = 0;
    DB::table('audit_logs')
        ->where('created_at', '<', now()->subDays($days)->startOfDay())
        ->orderBy('id')
        ->chunkById(500, function ($rows) use (&$pruned, $dryRun): void {
            if ($dryRun) {
                $pruned += $rows->count();

                return;
            }
            $pruned += DB::table('audit_logs')->whereIn('id', $rows->pluck('id'))->delete();
        });

    $this->info(($dryRun ? '[dry run] ' : '')."pruned audit rows: {$pruned} (older than {$days} days).");
    Log::info('audit:prune completed.', ['pruned' => $pruned, 'retention_days' => $days, 'dry_run' => $dryRun]);

    return 0;
})->purpose('Apply the audit-log retention policy');

Schedule::command('notifications:prune')->dailyAt('03:10');
Schedule::command('audit:prune')->dailyAt('03:20');

/*
 * Automated daily database backup.
 *
 * Runs at 02:00 every morning. Requires:
 *   - mysqldump on the server PATH, or the MYSQLDUMP_PATH env variable set.
 *   - BACKUP_ENCRYPTION_KEY in .env (32-character random string).  Generate once with:
 *       php artisan tinker --execute "echo Str::random(32);"
 *   - BACKUP_RETENTION_DAYS in .env (default 30).
 *
 * To test manually:
 *   php artisan db:backup
 */
Schedule::command('db:backup')->dailyAt('02:00')->onFailure(function () {
    Log::error('Scheduled database backup failed.', ['command' => 'db:backup']);
});
