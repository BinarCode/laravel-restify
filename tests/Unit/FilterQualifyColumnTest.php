<?php

declare(strict_types=1);

namespace Binaryk\LaravelRestify\Tests\Unit;

use Binaryk\LaravelRestify\Filters\MatchFilter;
use Binaryk\LaravelRestify\Tests\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

class FilterQualifyColumnTest extends IntegrationTestCase
{
    #[Test]
    #[TestWith(['posts.title', 'posts.title'], 'plain column')]
    #[TestWith(['posts.attributes', 'posts'], 'attributes suffix is stripped')]
    public function it_qualifies_the_column(string $column, string $expected): void
    {
        $this->assertSame($expected, MatchFilter::make()->setColumn($column)->qualifyColumn());
    }

    #[Test]
    public function it_returns_an_empty_string_when_there_is_no_column(): void
    {
        $this->assertSame('', MatchFilter::make()->qualifyColumn());
    }
}
