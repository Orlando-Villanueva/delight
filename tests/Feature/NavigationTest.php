<?php

namespace Tests\Feature;

use App\Models\ReadingLog;
use App\Models\ReadingPlan;
use App\Models\ReadingPlanSubscription;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

const AUTHENTICATED_SHELL_SCRIPT = 'js/components/authenticated-shell.js';

beforeEach(function () {
    Route::middleware(['web', 'auth'])->get('/_tests/legacy-shell', fn () => view('layouts.authenticated'));
    $this->getLegacyShell = fn (?User $user = null) => $this->actingAs($user ?? User::factory()->create())->get('/_tests/legacy-shell');
    $this->getHtmx = fn (string $path, ?User $user = null) => $this->actingAs($user ?? User::factory()->create())->get($path, [
        'HX-Request' => 'true',
    ]);
});

describe('Navigation Component Rendering', function () {
    it('renders desktop sidebar navigation for authenticated users', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();
        $response->assertSee('Dashboard');
        $response->assertSee('Log Reading');
        $response->assertSee('History');
    });

    it('renders a consistent house outline for the legacy desktop and mobile Home links', function () {
        $response = ($this->getLegacyShell)();
        $response->assertSuccessful();
        $path = 'M3 10l9-7 9 7v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM9 21v-6h6v6';
        $document = new DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new DOMXPath($document);

        foreach (['desktop-sidebar-navigation', 'mobile-bottom-navigation'] as $id) {
            expect($xpath->query('//*[@id="'.$id.'"]//*[@hx-get="'.route('dashboard').'"]//*[local-name()="path"][@d="'.$path.'"]')->length)->toBe(1);
        }
    });

    it('renders desktop navbar with logo and user profile', function () {
        $user = User::factory()->create([
            'name' => 'John Doe',
            'email' => 'john@example.com',
        ]);

        $response = ($this->getLegacyShell)($user);

        $response->assertSuccessful();
        $response->assertSee(config('app.name'));
        $response->assertSee('John Doe');
        $response->assertSee('john@example.com');
        $response->assertSee('Sign out');
    });

    it('renders mobile bottom navigation bar', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();
        // Check for sr-only labels in mobile navigation
        $response->assertSee('Dashboard', false);
        $response->assertSee('History', false);
        $response->assertSee('content="width=device-width, initial-scale=1, viewport-fit=cover"', false);
        $response->assertSee('px-mobile-safe pt-mobile-safe pb-3', false);
        $response->assertSee('z-stack-nav', false);
        $response->assertSee('bottom-mobile-nav-safe', false);
        $response->assertSee('pb-mobile-nav-safe lg:pb-4', false);
    });

    it('defines safe area utilities for mobile navigation spacing', function () {
        $css = file_get_contents(resource_path('css/app.css'));

        expect($css)
            ->toContain('.bottom-mobile-nav-safe')
            ->toContain('bottom: calc(1rem + env(safe-area-inset-bottom, 0px));')
            ->toContain('.pb-mobile-nav-safe')
            ->toContain('padding-bottom: calc(6rem + env(safe-area-inset-bottom, 0px));')
            ->toContain('@media (width >= 64rem)')
            ->toContain('padding-bottom: 1rem;');
    });

    it('centers the log reading action in the mobile bottom navigation order', function () {
        $response = ($this->getLegacyShell)();

        $content = substr($response->getContent(), strpos($response->getContent(), 'id="mobile-bottom-navigation"'));

        expect(strpos($content, 'id="mobile-plans-link"'))
            ->toBeLessThan(strpos($content, 'hx-get="'.route('logs.create').'"'))
            ->and(strpos($content, 'hx-get="'.route('logs.create').'"'))
            ->toBeLessThan(strpos($content, 'hx-get="'.route('logs.index').'"'))
            ->and(strpos($content, 'hx-get="'.route('logs.index').'"'))
            ->toBeLessThan(strpos($content, 'hx-get="'.route('achievements.index').'"'));
    });

    it('displays user initial in profile avatar', function () {
        $user = User::factory()->create([
            'name' => 'Alice Smith',
        ]);

        $response = ($this->getLegacyShell)($user);

        $response->assertSuccessful();
        // Should display first letter of name
        $response->assertSee('A', false);
    });

    it('renders user avatar image when an avatar URL is set', function () {
        $user = User::factory()->create([
            'avatar_url' => 'https://example.com/avatar.jpg',
        ]);

        $response = ($this->getLegacyShell)($user);

        $response->assertSuccessful();
        $response->assertSee('https://example.com/avatar.jpg', false);
        $response->assertSee('referrerpolicy="no-referrer"', false);
    });

    it('renders Log Reading button in desktop navbar', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();
        $response->assertSee('Log Reading');
        $response->assertSee(route('logs.create'));
    });

    it('renders collapsible desktop sidebar controls without persisted browser storage', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();

        expect($response->getContent())
            ->toContain('x-data="authenticatedShell()"')
            ->toContain('x-on:click="toggleSidebar()"')
            ->toContain('aria-controls="desktop-sidebar-navigation"')
            ->toContain('Expand sidebar')
            ->toContain('Collapse sidebar')
            ->not->toContain('currentSidebarPath: window.location.pathname')
            ->not->toContain('aria-label="{{ $label }}"')
            ->not->toContain('compactSidebarQuery: null')
            ->not->toContain('localStorage')
            ->not->toContain('sessionStorage');

        $authenticatedShell = file_get_contents(resource_path(AUTHENTICATED_SHELL_SCRIPT));

        expect($authenticatedShell)
            ->toContain('export const authenticatedShell')
            ->toContain('sidebarCollapsed: false')
            ->toContain('sidebarUserToggled: false')
            ->toContain("matchMedia('(min-width: 1024px) and (max-width: 1279.98px)')")
            ->not->toContain('localStorage')
            ->not->toContain('sessionStorage');
    });
});

describe('HTMX Navigation Requests', function () {
    it('redirects legacy :dataset requests to the full Inertia document', function (string $path) {
        $response = ($this->getHtmx)($path);
        $response->assertSuccessful()->assertHeader('HX-Redirect', url($path));
        $response->assertDontSee('<html>', false);
        $response->assertDontSee('<!DOCTYPE', false);
    })->with([
        'log reading form' => '/logs/create',
        'history' => '/logs',
        'settings' => '/settings',
        'achievements' => '/achievements',
        'feedback' => '/feedback',
        'plans catalogue' => '/plans',
        'selected plan day' => '/plans/standard-canonical/today?day=4',
    ]);

    it('redirects HTMX dashboard navigation to the Inertia page', function () {
        ($this->getHtmx)('/dashboard')->assertOk()
            ->assertHeader('HX-Redirect', route('dashboard'));
    });

    it('returns full layout for a standard legacy shell request', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();
        // Standard requests should include full HTML layout
        $response->assertSee('<html', false);
        $response->assertSee('<!DOCTYPE', false);
    });

    it('renders :dataset in the standard legacy shell layout', function (array $expectedMarkup) {
        $response = ($this->getLegacyShell)();
        $response->assertSuccessful();

        foreach ($expectedMarkup as $markup) {
            $response->assertSee($markup, false);
        }
    })->with([
        'HTMX navigation attributes' => [['hx-get', 'hx-target', 'hx-swap', 'hx-push-url']],
        'page container target' => [['hx-target="#page-container"', 'id="page-container"']],
    ]);

    it('renders global page navigation loading feedback without replacing form save indicators', function () {
        $user = User::factory()->create();

        $dashboardResponse = ($this->getLegacyShell)($user);

        $dashboardResponse->assertSuccessful();
        $dashboardResponse->assertSee('<progress', false);
        $dashboardResponse->assertSee('id="page-navigation-loading"', false);
        $dashboardResponse->assertSee('data-page-navigation-loading', false);
        $dashboardResponse->assertSee('max="100"', false);
        $dashboardResponse->assertSee('value="0"', false);

        $script = file_get_contents(resource_path('js/app.js'));

        expect($script)
            ->toContain("document.getElementById('page-navigation-loading')")
            ->toContain("target?.id === 'page-container'")
            ->toContain('pageNavigationLoading.value = 70')
            ->toContain('pageNavigationLoading.value = 100')
            ->toContain("document.body.addEventListener('htmx:beforeRequest'")
            ->toContain("document.body.addEventListener('htmx:afterRequest', hideIfPageContainerRequest)");

        $response = $this->actingAs($user)->get(route('logs.create'));

        $response->assertSuccessful();
        $response->assertDontSee('data-reading-log-island', false);
        expect(readingLogPageProps($response)['submitUrl'])->toBe(route('logs.store'));
    });

    it('wires offline retry buttons to reset scroll before reloading', function () {
        $script = file_get_contents(resource_path('js/app.js'));

        expect($script)
            ->toContain('[data-offline-retry]')
            ->toContain("history.scrollRestoration = 'manual'")
            ->toContain("globalThis.scrollTo({ top: 0, left: 0, behavior: 'auto' })")
            ->toContain("document.querySelector('main.flex-1')?.scrollTo({ top: 0, left: 0 })")
            ->toContain('globalThis.location.replace(globalThis.location.href)')
            ->not->toContain('navigator.onLine');
    });
});

describe('Navigation Routes', function () {
    it('navigates to dashboard successfully', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertSuccessful();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('Dashboard', false));
    });

    it('navigates to log reading form successfully', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('logs.create'));

        $response->assertSuccessful();
        $response->assertInertia(fn (AssertableInertia $page) => $page->component('LogReading', false));
    });

    it('provides today and yesterday as reading date choices', function () {
        $user = User::factory()->create(['reading_timezone' => 'UTC']);
        $response = $this->actingAs($user)->get(route('logs.create'))->assertOk();
        $config = readingLogPageProps($response);
        expect($config['dates'])->toBe(['today' => today()->toDateString(), 'yesterday' => today()->subDay()->toDateString()])
            ->and($config['values']['date_read'])->toBe(today()->toDateString());
    });

    it('keeps yesterday available when yesterday is already logged', function () {
        $user = User::factory()->create(['reading_timezone' => 'UTC']);
        ReadingLog::factory()->for($user)->create(['date_read' => today()->subDay()->toDateString()]);
        $response = $this->actingAs($user)->get(route('logs.create'))->assertOk();
        expect(readingLogPageProps($response)['dates']['yesterday'])->toBe(today()->subDay()->toDateString());
    });

    it('navigates to reading history successfully', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('logs.index'));

        $response->assertSuccessful();
        $response->assertInertia(fn ($page) => $page->component('History')->has('days')->has('today'));
    });
});

describe('Navigation Logout Functionality', function () {
    it('logs out user successfully via navigation logout button', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect('/');
        $this->assertGuest();
    });

    it('includes CSRF token in logout form', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();
        $response->assertSee('name="_token"', false);
    });

    it('logout button is only accessible to authenticated users', function () {
        $response = $this->post(route('logout'));

        // Should redirect to login if not authenticated
        $response->assertRedirect(route('login'));
    });
});

describe('Dark Mode Support', function () {
    it('includes dark mode classes for the :dataset', function (array $expectedClasses) {
        $response = ($this->getLegacyShell)();
        $response->assertSuccessful();

        foreach ($expectedClasses as $class) {
            $response->assertSee($class, false);
        }
    })->with([
        'desktop sidebar' => [['dark:bg-gray-800', 'dark:text-white', 'dark:hover:bg-gray-700']],
        'desktop navbar' => [['dark:bg-gray-800', 'dark:border-gray-700']],
        'mobile bottom bar' => [['dark:bg-gray-800/80', 'dark:border-gray-700']],
    ]);
});

describe('Responsive Design', function () {
    it('renders the :dataset responsive class', function (string $responsiveClass) {
        $response = ($this->getLegacyShell)();
        $response->assertSuccessful();
        $response->assertSee($responsiveClass, false);
    })->with([
        'desktop sidebar visibility' => 'hidden lg:flex',
        'mobile bottom bar visibility' => 'lg:hidden',
        'desktop Log Reading button visibility' => 'hidden lg:inline-flex',
    ]);

    it('defaults the desktop sidebar to a compact rail below xl and expanded at xl', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();

        expect($response->getContent())
            ->toContain('w-20 xl:w-64')
            ->toContain("sidebarCollapsed ? '!w-20' : '!w-64'")
            ->toContain('data-sidebar-icon-slot')
            ->toContain("sidebarCollapsed ? '!max-w-0 !opacity-0 !ms-0' : '!max-w-40 !opacity-100 !ms-1'")
            ->not->toContain("'justify-center': sidebarIconRail()")
            ->not->toContain("sidebarCollapsed ? 'sr-only' : ''");
    });

    it('keeps the desktop sidebar icon column fixed while labels animate', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();

        $content = $response->getContent();
        $authenticatedShell = file_get_contents(resource_path(AUTHENTICATED_SHELL_SCRIPT));

        expect($authenticatedShell)
            ->toContain('setSidebarCollapsed(shouldCollapse)')
            ->not->toContain('sidebarIconRail()')
            ->not->toContain('sidebarIconRailActive');

        expect($content)
            ->toContain('data-sidebar-icon-slot')
            ->toContain('inline-flex h-6 w-10 shrink-0 items-center justify-center')
            ->not->toContain("'justify-center': sidebarIconRail()")
            ->toContain('max-w-0 overflow-hidden whitespace-nowrap opacity-0')
            ->toContain('xl:ms-1 xl:max-w-40 xl:opacity-100')
            ->toContain('transition-[max-width,opacity,margin]')
            ->toContain('motion-reduce:transition-none')
            ->toContain("sidebarCollapsed ? '!max-w-0 !opacity-0 !ms-0' : '!max-w-40 !opacity-100 !ms-1'")
            ->not->toContain('x-bind:aria-hidden="sidebarCollapsed.toString()"');
    });

    it('keeps the desktop active navigation state synchronized with HTMX history', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();

        expect($response->getContent())
            ->toContain('x-data="authenticatedShell()"')
            ->toContain("isSidebarPathActive('/dashboard', false)")
            ->toContain("isSidebarPathActive('/plans', true)");

        $authenticatedShell = file_get_contents(resource_path(AUTHENTICATED_SHELL_SCRIPT));

        expect($authenticatedShell)
            ->toContain('currentSidebarPath: globalThis.location.pathname')
            ->toContain("document.body.addEventListener('htmx:pushedIntoHistory', syncSidebarPath)")
            ->toContain("document.body.addEventListener('htmx:historyRestore', syncSidebarPath)")
            ->toContain("globalThis.addEventListener('popstate', syncSidebarPath)")
            ->toContain('isSidebarPathActive(targetPath, matchPrefix)')
            ->toContain("if (!matchPrefix || normalizedTargetPath === '/')");
    });

    it('matches the plans section when the smart destination targets an active plan', function () {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create();

        ReadingPlanSubscription::factory()
            ->for($user)
            ->for($plan)
            ->create();

        $response = ($this->getLegacyShell)($user);

        $response->assertSuccessful();

        $content = $response->getContent();
        $plansLink = substr($content, strpos($content, 'id="desktop-plans-link"'));

        expect($plansLink)
            ->toContain('hx-get="'.route('plans.today', $plan).'"')
            ->toContain("isSidebarPathActive('/plans', true)");
    });
});

describe('Accessibility Features', function () {
    it('includes :dataset accessibility markup', function (string $markup) {
        $response = ($this->getLegacyShell)();
        $response->assertSuccessful();
        $response->assertSee($markup, false);
    })->with([
        'screen-reader-only labels' => 'sr-only',
        'aria-hidden decorative icons' => 'aria-hidden="true"',
    ]);

    it('marks the active desktop navigation link accessibly and visually', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();

        expect($response->getContent())
            ->toContain("x-bind:aria-current=\"isSidebarPathActive('/dashboard', false) ? 'page' : null\"")
            ->toContain("'bg-primary-50 text-primary-700 dark:bg-gray-700': isSidebarPathActive('/dashboard', false)")
            ->toContain('text-gray-900 transition-colors hover:bg-primary-50 dark:text-white dark:hover:bg-gray-700')
            ->not->toContain("'bg-primary-50 text-primary-700 dark:bg-gray-700 dark:text-white':")
            ->toContain('data-sidebar-nav-link')
            ->not->toContain("'!border-primary-600': isSidebarPathActive('/dashboard', false)");
    });

    it('renders the sidebar toggle in a quiet utility row with consistent spacing', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();

        $content = $response->getContent();
        $control = substr(
            $content,
            strpos($content, 'data-sidebar-control'),
            strpos($content, 'id="desktop-sidebar-navigation"') - strpos($content, 'data-sidebar-control'),
        );

        expect($content)
            ->toContain('data-sidebar-control')
            ->toContain('mb-2 flex h-10')
            ->toContain("sidebarCollapsed ? 'justify-center' : 'justify-end'")
            ->toContain('bg-transparent')
            ->not->toContain('absolute top-2 z-10')
            ->not->toContain('shadow-xs')
            ->not->toContain('border-b border-gray-200 bg-gray-50/80');

        expect($control)
            ->toContain('focus-visible:ring-2')
            ->toContain('focus-visible:ring-primary-500')
            ->not->toContain('focus:ring-2')
            ->not->toContain('focus:ring-primary-500');

        expect($control)->not->toContain('border border-gray-200');
    });

    it('includes aria-expanded attribute on dropdown button', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();
        $response->assertSee('aria-expanded', false);
    });

    it('includes accessible label for dropdown button', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();
        $response->assertSee('sr-only', false);
        $response->assertSee('Open user menu', false);
    });
});

describe('Navigation URL Management', function () {
    it('provides full-page admin links in the sidebar and profile menu only for admins', function (bool $isAdmin) {
        config(['mail.admin_address' => 'admin@example.com']);
        $user = User::factory()->create([
            'email' => $isAdmin ? 'admin@example.com' : 'reader@example.com',
        ]);

        $response = ($this->getLegacyShell)($user);
        $response->assertSuccessful();
        $adminUrl = route('filament.admin.pages.admin-home');
        $document = new DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new DOMXPath($document);
        $links = $xpath->query('//a[@href="'.$adminUrl.'"]');

        expect($links->length)->toBe($isAdmin ? 3 : 0);

        foreach ($links as $link) {
            expect(preg_replace('/\s+/', ' ', trim($link->textContent)))->toBe('Admin');
            expect($link->hasAttribute('hx-get'))->toBeFalse();
        }

        expect($xpath->query('//ul[@id="desktop-sidebar-navigation"]//a[@href="'.$adminUrl.'"]')->length)->toBe(0);

        $response->assertDontSee('hx-get="'.$adminUrl.'"', false);
    })->with(['admin' => true, 'reader' => false]);

    it('uses named routes for navigation links', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();
        $response->assertSee(route('dashboard'));
        $response->assertSee(route('logs.create'));
        $response->assertSee(route('logs.index'));
    });

    it('preserves HTMX wiring on collapsible desktop sidebar links', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();

        $content = $response->getContent();
        $sidebar = substr($content, strpos($content, 'id="desktop-sidebar-navigation"'));

        expect($sidebar)
            ->toContain('hx-get="'.route('dashboard').'"')
            ->toContain('hx-get="'.route('logs.create').'"')
            ->toContain('hx-target="#page-container"')
            ->toContain('hx-swap="innerHTML"')
            ->toContain('hx-push-url="true"')
            ->toContain('title="Dashboard"')
            ->toContain('title="Log Reading"');
    });
});

describe('Navigation Component Integration', function () {
    it('scopes HTMX history restoration to the page container', function () {
        $response = ($this->getLegacyShell)();

        $response->assertSuccessful();
        $response->assertSee('id="page-container"', false);
        $response->assertSee('hx-history-elt', false);
    });
});

describe('Brand Styling', function () {
    it('uses brand styling for the :dataset', function (array $expectedClasses) {
        $response = ($this->getLegacyShell)();
        $response->assertSuccessful();

        foreach ($expectedClasses as $class) {
            $response->assertSee($class, false);
        }
    })->with([
        'profile avatar' => [['bg-primary-500', 'focus:ring-primary-300']],
        'Log Reading button' => [['bg-accent-500', 'hover:bg-accent-600']],
        'sidebar hover states' => [['hover:bg-primary-50']],
    ]);
});
