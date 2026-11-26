<?php

namespace App\Crs\Filament\Traits;

use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use ReflectionClass;

trait HasCustomBreadcrumbs
{
    public function getBreadcrumbs(): array
    {
        $target = method_exists(static::class, 'getResource') && static::getResource()
            ? static::getResource()
            : static::class;

        $reflection = new ReflectionClass($target);

        // 1. Determine Navigation Group
        $navigationGroup = null;
        if (method_exists($target, 'getNavigationGroup') && filled($target::getNavigationGroup())) {
            $navigationGroup = $target::getNavigationGroup();
        } elseif ($reflection->hasProperty('navigationGroup')) {
            $property = $reflection->getProperty('navigationGroup');
            $property->setAccessible(true);
            $navigationGroup = $property->getValue();
        }

        $fullNavGroup = $navigationGroup ? (Str::title(Str::lower($navigationGroup)) . (strtolower($navigationGroup) === "main" ? ' Menu' : '')) : null;

        // Check if this belongs to the Reports section
        $isReportsDomain =
            strtolower($navigationGroup ?? '') === 'reports' ||
            Str::contains(class_basename(static::class), ['Report', 'ReadyReport', 'ReportHistory']) ||
            Str::contains(class_basename($target), ['Report', 'ReadyReport', 'ReportHistory']);

        $breadcrumbs = [];

        if (!empty($fullNavGroup)) {
            $breadcrumbs['#group'] = $fullNavGroup;
        }

        // 2. Enforce Strict Hierarchy for Reports Domain: Main Menu / Reports / [Page Name]
        if ($isReportsDomain) {
            $reportsUrl = '#';

            // Directly target the ProjectReport page URL
            if (class_exists(\App\Crs\Filament\Pages\ProjectReport::class)) {
                $reportsUrl = \App\Crs\Filament\Pages\ProjectReport::getUrl();
            } else {
                // Fallback scan through registered panel pages
                foreach (Filament::getCurrentPanel()->getPages() as $page) {
                    $className = is_string($page) ? $page : get_class($page);
                    $shortName = class_basename($className);
                    if ($shortName === 'ProjectReport' || strtolower($shortName) === 'projectreport') {
                        if (method_exists($className, 'getUrl')) {
                            $reportsUrl = $className::getUrl();
                            break;
                        }
                    }
                }
            }

            $breadcrumbs[$reportsUrl] = 'Reports';

            // Determine terminal page label
            $pageLabel = method_exists($this, 'getBreadcrumb') ? $this->getBreadcrumb() : Str::title(class_basename(static::class));

            if (method_exists(static::class, 'getResource') && static::getResource()) {
                $resource = static::getResource();
                $resourceName = method_exists($resource, 'getNavigationLabel')
                    ? $resource::getNavigationLabel()
                    : Str::plural(ucfirst($resource::getModelLabel()));
                if (strtolower($pageLabel) === 'list') {
                    $pageLabel = $resourceName;
                }
            }

            $className = class_basename(static::class);
            $targetClassName = class_basename($target);
            if ($className === 'ManageReadyReports' || $targetClassName === 'ReadyReportResource') {
                $pageLabel = 'Ready Reports';
            } elseif ($className === 'ManageReportHistories' || $targetClassName === 'ReportHistoryResource') {
                $pageLabel = 'Reports History';
            } elseif ($className === 'ProjectReport' || str_contains($className, 'ProjectReport')) {
                $pageLabel = 'New Report';
            }

            $breadcrumbs['##'] = new HtmlString(
                "<span class='font-bold text-black dark:text-white'>{$pageLabel}</span>"
            );

            return $breadcrumbs;
        }

        // 3. Handle Other Resources & Pages (Standard Logic)
        $parentItem = null;
        $parentUrl = '#';

        if (method_exists($target, 'getNavigationParentItem') && filled($target::getNavigationParentItem())) {
            $parentItem = $target::getNavigationParentItem();
        } elseif ($reflection->hasProperty('navigationParentItem')) {
            $property = $reflection->getProperty('navigationParentItem');
            $property->setAccessible(true);
            $parentItem = $property->getValue();
        }

        if ($parentItem) {
            if (class_exists($parentItem)) {
                $parentUrl = method_exists($parentItem, 'getUrl') ? $parentItem::getUrl() : '#';
                $parentItem = method_exists($parentItem, 'getNavigationLabel')
                    ? $parentItem::getNavigationLabel()
                    : (method_exists($parentItem, 'getModelLabel') ? ucfirst($parentItem::getModelLabel()) : class_basename($parentItem));
            } else {
                $parentLabel = $parentItem;
                $parentItem = Str::title($parentItem);

                foreach (Filament::getCurrentPanel()->getResources() as $res) {
                    if (strtolower($res::getNavigationLabel() ?? '') === strtolower($parentLabel)) {
                        $parentUrl = $res::getUrl('index');
                        break;
                    }
                }
                if ($parentUrl === '#') {
                    foreach (Filament::getCurrentPanel()->getPages() as $page) {
                        if (method_exists($page, 'getNavigationLabel') && strtolower($page::getNavigationLabel() ?? '') === strtolower($parentLabel)) {
                            $parentUrl = $page::getUrl();
                            break;
                        }
                    }
                }
            }
        }

        if (!empty($parentItem)) {
            $breadcrumbs[$parentUrl] = $parentItem;
        }

        // Handle Resource Pages
        if (method_exists(static::class, 'getResource') && static::getResource()) {
            $resource = static::getResource();
            $resourceName = method_exists($resource, 'getNavigationLabel')
                ? $resource::getNavigationLabel()
                : Str::plural(ucfirst($resource::getModelLabel()));

            $pageLabel = $this->getBreadcrumb();
            if (strtolower($pageLabel) === 'list') {
                $pageLabel = $resourceName;
            }

            $isIndexPage = false;
            foreach ($resource::getPages() as $key => $page) {
                if ($key === 'index' && static::class === $page->getPage()) {
                    $isIndexPage = true;
                    break;
                }
            }

            if ($isIndexPage && strtolower(trim($resourceName)) === strtolower(trim($pageLabel))) {
                $breadcrumbs['##'] = new HtmlString(
                    "<span class='font-bold text-black dark:text-white'>{$pageLabel}</span>"
                );
                return $breadcrumbs;
            }

            $breadcrumbs[$resource::getUrl('index')] = $resourceName;

            $breadcrumbs['##'] = new HtmlString(
                "<span class='font-bold text-black dark:text-white'>{$pageLabel}</span>"
            );

            return $breadcrumbs;
        }

        // Fallback for Standard Standalone Pages & Dashboard
        $pageLabel = $this->getBreadcrumb();

        $breadcrumbs['##'] = new HtmlString(
            "<span class='font-bold text-black dark:text-white'>{$pageLabel}</span>"
        );

        return $breadcrumbs;
    }
}