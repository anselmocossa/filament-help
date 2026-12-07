<?php

namespace Filament\Help\Support;

use Filament\Help\Pages\HelpArticle;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Resources\Resource;
use Illuminate\Support\Str;
use Throwable;

/**
 * Names screens and the scopes of their components (RF-01).
 *
 *   resource page  {product}.{resource slug, / as .}.{key in getPages()}
 *   loose page     {product}.pages.{slug, / as .}
 */
class Screens
{
    /**
     * `screens: ['*']` in an article (or `screen: '*'` in a tour): help for every
     * screen. The article is the "What is this app?" of the screens that have no
     * article of their own, its hotspots apply everywhere and the tour is offered
     * on every screen. Meant for what every page shares: the topbar, the navigation.
     */
    public const EVERY = '*';

    /**
     * The items of Filament's topbar that the plugin tags in the browser (Filament
     * draws them with no hook for an attribute): `{product}.topbar.{item}`.
     *
     * @var array<int, string>
     */
    public const TOPBAR = ['search', 'notifications', 'user-menu', 'sidebar', 'help'];

    /**
     * @return array<int, string>
     */
    public static function topbarTags(string $product): array
    {
        return array_map(fn (string $item): string => $product.'.topbar.'.$item, self::TOPBAR);
    }

    public static function dotted(string $value): string
    {
        // Route parameters (`wizard/{report}`) are not part of a name.
        $value = preg_replace('#/?\{[^}]*\}\??#', '', $value) ?? $value;

        return trim(preg_replace('/[^A-Za-z0-9_.-]+/', '-', str_replace('/', '.', $value)) ?? '', '.-');
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public static function resourceScope(string $resource, string $product): string
    {
        return $product.'.'.self::dotted($resource::getSlug());
    }

    /**
     * @param  class-string<Page>  $page
     */
    public static function pageScope(string $page, string $product): string
    {
        // A page at the root of the panel (a home page) has an empty slug: it is
        // `{product}.pages.home`, not `{product}.pages.` with nothing after the dot.
        return $product.'.pages.'.(self::dotted($page::getSlug()) ?: 'home');
    }

    /**
     * The key of a resource page in getPages(): `edit`, `index`, `pricing`...
     *
     * @param  class-string<resource>  $resource
     * @param  class-string  $page
     */
    public static function pageKey(string $resource, string $page): string
    {
        foreach ($resource::getPages() as $key => $registration) {
            if ($registration->getPage() === $page) {
                return (string) $key;
            }
        }

        return Str::kebab(Str::beforeLast(class_basename($page), 'Page') ?: class_basename($page));
    }

    /**
     * @param  class-string  $page
     */
    public static function forPage(string $page, string $product): ?string
    {
        try {
            if (is_subclass_of($page, ResourcePage::class)) {
                /** @var class-string<resource> $resource */
                $resource = $page::getResource();

                return self::resourceScope($resource, $product).'.'.self::dotted(self::pageKey($resource, $page));
            }

            if (is_subclass_of($page, Page::class)) {
                return self::pageScope($page, $product);
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * The scope of the components of a Livewire component: `{product}.{resource}`,
     * `{product}.{resource}.{relation}` for a relation manager and
     * `{product}.pages.{slug}` for a loose page. Null when there is no screen
     * to tie it to (a widget, for instance).
     */
    public static function scopeFor(mixed $livewire, string $product): ?string
    {
        try {
            if ($livewire instanceof RelationManager) {
                $page = $livewire->getPageClass();

                if (! is_subclass_of($page, ResourcePage::class)) {
                    return null;
                }

                return self::resourceScope($page::getResource(), $product).'.'.self::dotted($livewire::getRelationshipName());
            }

            if ($livewire instanceof ResourcePage) {
                return self::resourceScope($livewire::getResource(), $product);
            }

            if ($livewire instanceof Page) {
                return self::pageScope($livewire::class, $product);
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Every screen of a panel, from its resources and pages.
     *
     * @return array<int, string>
     */
    public static function all(Panel $panel, string $product): array
    {
        $screens = [];

        foreach ($panel->getResources() as $resource) {
            if (! is_string($resource) || ! is_subclass_of($resource, Resource::class)) {
                continue;
            }

            foreach ($resource::getPages() as $key => $registration) {
                $screens[] = self::resourceScope($resource, $product).'.'.self::dotted((string) $key);
            }
        }

        foreach ($panel->getPages() as $page) {
            if (! is_string($page) || $page === HelpArticle::class || ! is_subclass_of($page, Page::class)) {
                continue;
            }

            $screens[] = self::pageScope($page, $product);
        }

        return array_values(array_unique($screens));
    }
}
