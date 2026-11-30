<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    private function router(): Router
    {
        $router = new Router();
        $router->add('GET', '/api/tasks/{id}', fn (Request $r): Response => Response::json(['id' => $r->routeId()]));

        return $router;
    }

    public function testRouteParametersAreExtracted(): void
    {
        $response = $this->router()->dispatch(new Request('GET', '/api/tasks/42'));

        $this->assertSame(['id' => 42], $response->body);
    }

    public function testWrongMethodIs405(): void
    {
        try {
            $this->router()->dispatch(new Request('DELETE', '/api/tasks/42'));
            $this->fail('Expected 405');
        } catch (HttpException $e) {
            $this->assertSame(405, $e->status);
        }
    }

    public function testUnknownPathOrNonNumericIdIs404(): void
    {
        foreach (['/api/nope', '/api/tasks/abc', '/api/tasks/0'] as $path) {
            try {
                $this->router()->dispatch(new Request('GET', $path));
                $this->fail("Expected 404 for {$path}");
            } catch (HttpException $e) {
                $this->assertSame(404, $e->status);
            }
        }
    }
}
