<?php

declare(strict_types=1);

namespace Binaryk\LaravelRestify\Tests\Unit;

use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\Tests\Fixtures\Post\Post;
use Binaryk\LaravelRestify\Tests\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

class RestifyRequestModelTest extends IntegrationTestCase
{
    #[Test]
    public function it_returns_a_new_model_of_the_repository_named_by_the_uri_key(): void
    {
        $model = RestifyRequest::create('/')->model('posts');

        $this->assertInstanceOf(Post::class, $model);
        $this->assertFalse($model->exists);
    }
}
