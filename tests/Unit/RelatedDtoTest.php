<?php

declare(strict_types=1);

namespace Binaryk\LaravelRestify\Tests\Unit;

use Binaryk\LaravelRestify\Filters\RelatedDto;
use Binaryk\LaravelRestify\Tests\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

class RelatedDtoTest extends IntegrationTestCase
{
    #[Test]
    public function it_reports_a_relationship_as_resolved_once_marked(): void
    {
        $dto = new RelatedDto;

        $this->assertFalse($dto->isResolved('posts'));

        $dto->resolved('posts');

        $this->assertTrue($dto->isResolved('posts'));
        $this->assertFalse($dto->isResolved('comments'));

        $dto->reset();

        $this->assertFalse($dto->isResolved('posts'));
    }
}
