<?php

declare(strict_types=1);

namespace Binaryk\LaravelRestify\Tests\Unit\Http;

use Binaryk\LaravelRestify\Http\Controllers\RestResponse;
use Binaryk\LaravelRestify\Tests\IntegrationTestCase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

class RestResponseDumpTest extends IntegrationTestCase
{
    #[Test]
    public function dumping_a_query_exception_returns_500_instead_of_crashing_on_its_sqlstate_code(): void
    {
        Route::get('/dump-query-exception', function () {
            try {
                DB::select('select * from a_table_that_does_not_exist');
            } catch (QueryException $exception) {
                return (new RestResponse)->dump($exception, true)->respond();
            }
        });

        $response = $this->getJson('/dump-query-exception')->assertStatus(RestResponse::REST_RESPONSE_ERROR_CODE);

        $this->assertStringContainsString('a_table_that_does_not_exist', $response->getContent());
    }

    #[Test]
    public function dumping_an_exception_with_the_default_code_returns_500(): void
    {
        Route::get('/dump-default-code-exception', fn () => (new RestResponse)->dump(new RuntimeException('boom'), true)->respond());

        $this->withoutExceptionHandling();

        $this->getJson('/dump-default-code-exception')
            ->assertStatus(RestResponse::REST_RESPONSE_ERROR_CODE);
    }
}
