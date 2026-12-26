<?php

namespace App\Console\Commands;

use App\Models\Student;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 25A: the student endpoints that carry the peaks, called in-process as one student, with the
 * number of database queries and the time each takes. Run on a copy of production data before a
 * release; the load test (tests/load) then shows what the servers carry.
 */
class ProfileEndpoints extends Command
{
    protected $signature = 'mva:profile {student : Student id} {--repeat=5}';

    protected $description = 'Queries and time for the busiest student endpoints (Sprint 25A)';

    public const PATHS = ['/api/v1/me', '/api/v1/plan/today', '/api/v1/tips/latest', '/api/v1/skills', '/api/v1/community/qotd', '/api/v1/community/batch', '/api/v1/tests', '/api/v1/admission/certificates', '/api/v1/habit'];

    public function handle(Kernel $kernel): int
    {
        $student = Student::findOrFail((int) $this->argument('student'));
        $token = $student->createToken('profile', ['study'])->plainTextToken;
        $rows = [];
        foreach (self::PATHS as $path) {
            $times = [];
            $queries = 0;
            $status = 0;
            for ($i = 0; $i < (int) $this->option('repeat'); $i++) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $start = hrtime(true);
                $req = Request::create($path, 'GET', server: ['HTTP_AUTHORIZATION' => "Bearer {$token}", 'HTTP_ACCEPT' => 'application/json']);
                $res = $kernel->handle($req);
                $times[] = (hrtime(true) - $start) / 1e6;
                $queries = count(DB::getQueryLog());
                $status = $res->getStatusCode();
                $kernel->terminate($req, $res);
                app('auth')->forgetGuards();
            }
            sort($times);
            $rows[] = [$path, $status, $queries, round($times[intdiv(count($times), 2)], 1), round(max($times), 1)];
        }
        $student->tokens()->where('name', 'profile')->delete();
        $this->table(['Endpoint', 'Status', 'Queries', 'Median ms', 'Max ms'], $rows);

        return self::SUCCESS;
    }
}
