<?php

namespace Label84\TagManager\Tests\Http\Middleware;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Facade;
use Illuminate\Testing\TestResponse;
use Label84\TagManager\Facades\TagManager as TagManagerFacade;
use Label84\TagManager\Http\Middleware\TagManagerMiddleware;
use Label84\TagManager\TagManager;
use Label84\TagManager\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class TagManagerMiddlewareTest extends TestCase
{
    private string $sessionPath;

    private ?string $sessionId = null;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        // Use a real session store, so the flashed data is serialized between requests.
        $this->sessionPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laravel-tagmanager-sessions-'.bin2hex(random_bytes(8));

        (new Filesystem)->ensureDirectoryExists($this->sessionPath);

        $app['config']->set('session.driver', 'file');
        $app['config']->set('session.files', $this->sessionPath);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->sessionPath);

        parent::tearDown();
    }

    protected function defineRoutes($router): void
    {
        $router->middleware(['web', TagManagerMiddleware::class])->group(function (Router $router) {
            $router->get('login', function () {
                TagManagerFacade::login(['method' => 'password']);

                return redirect('home');
            });

            $router->get('ajax', fn () => response()->json(['ok' => true]));

            $router->get('home', fn () => Blade::render('<x-tagmanager-head />'));

            $router->get('dashboard', function () {
                TagManagerFacade::event('page_view', ['page' => 'dashboard']);

                return Blade::render('<x-tagmanager-head />');
            });
        });
    }

    public static function sessionSerializationProvider(): array
    {
        return [
            'php session serialization' => ['php'],
            'json session serialization' => ['json'],
        ];
    }

    #[DataProvider('sessionSerializationProvider')]
    public function test_data_pushed_before_a_redirect_is_rendered_on_the_next_page(string $serialization): void
    {
        config()->set('session.serialization', $serialization);

        $this->visit('login')->assertRedirect('home');

        $this->assertSame([
            ['event' => 'login', 'method' => 'password'],
        ], $this->dataLayerPushes($this->visit('home')));
    }

    #[DataProvider('sessionSerializationProvider')]
    public function test_flashed_data_is_kept_intact_across_requests_that_do_not_render_the_head_component(string $serialization): void
    {
        config()->set('session.serialization', $serialization);

        $this->visit('login')->assertRedirect('home');
        $this->visit('ajax')->assertOk();
        $this->visit('ajax')->assertOk();

        $this->assertSame([
            ['event' => 'login', 'method' => 'password'],
        ], $this->dataLayerPushes($this->visit('home')));
    }

    #[DataProvider('sessionSerializationProvider')]
    public function test_flashed_data_is_merged_with_data_pushed_on_the_next_page(string $serialization): void
    {
        config()->set('session.serialization', $serialization);

        $this->visit('login')->assertRedirect('home');

        $this->assertSame([
            ['event' => 'login', 'method' => 'password'],
            ['event' => 'page_view', 'page' => 'dashboard'],
        ], $this->dataLayerPushes($this->visit('dashboard')));
    }

    #[DataProvider('sessionSerializationProvider')]
    public function test_flashed_data_is_only_rendered_once(string $serialization): void
    {
        config()->set('session.serialization', $serialization);

        $this->visit('login')->assertRedirect('home');

        $this->assertCount(1, $this->dataLayerPushes($this->visit('home')));
        $this->assertSame([], $this->dataLayerPushes($this->visit('home')));
    }

    /**
     * Perform a GET request as if it were handled by a fresh PHP process: the
     * session is read back from storage and the TagManager starts empty.
     */
    private function visit(string $uri): TestResponse
    {
        $this->app->forgetInstance(TagManager::class);
        Facade::clearResolvedInstance('tagmanager');

        $this->app->forgetInstance('session.store');
        $this->app['session']->forgetDrivers();

        if ($this->sessionId !== null) {
            $this->withCookie(config('session.cookie'), $this->sessionId);
        }

        $response = $this->get($uri);

        $this->sessionId = $response->getCookie(config('session.cookie'))?->getValue() ?? $this->sessionId;

        return $response;
    }

    /**
     * Decode every `window.dataLayer.push(...)` call rendered by the head component.
     */
    private function dataLayerPushes(TestResponse $response): array
    {
        $response->assertOk();

        preg_match_all('/^window\.dataLayer\.push\((.*)\);\r?$/m', (string) $response->getContent(), $matches);

        return array_map(fn (string $json) => json_decode($json, true), $matches[1]);
    }
}
