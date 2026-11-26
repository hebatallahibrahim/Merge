<?php

namespace App\Crs\Filament\Support\ActionBars;

use App\Crs\Filament\Support\ActionBars\Presets\CreateRecordAction;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Illuminate\Support\HtmlString;

/**
 * Declarative list of NATIVE Filament actions shown in the shared action bar.
 *
 * It holds no business logic: every entry is a normal Filament Action / ActionGroup
 * (modals, validation, policies and Livewire all keep working). The bar only decides
 * which actions exist for a page. Visibility, and "render nothing when empty",
 * is handled by the page header view.
 *
 *   ResourceActionBar::make()
 *       ->create(ProjectResource::class)
 *       ->add(ExportAction::make())
 *       ->addIf(fn () => auth()->user()->can('import_project'), ImportAction::make());
 */
final class ResourceActionBar
{
    /** @var array<Action | ActionGroup> */
    protected array $actions = [];

    public static function make(): static
    {
        return new static;
    }

    public function add(Action | ActionGroup ...$actions): static
    {
        foreach ($actions as $action) {
            $this->actions[] = $action;
        }

        return $this;
    }

    /** Add actions only when the condition is true (evaluated when the page boots). */
    public function addIf(bool | Closure $condition, Action | ActionGroup ...$actions): static
    {
        if (value($condition)) {
            $this->add(...$actions);
        }

        return $this;
    }

    /**
     * "New <record>" link to the resource's create page.
     * Hidden automatically on the create page itself and when the user cannot create.
     *
     * @param  class-string  $resource
     */
    public function create(string $resource, ?string $label = null): static
    {
        return $this->add(CreateRecordAction::make($resource, $label));
    }

    /** Group several actions in one dropdown button (e.g. Import / Export). */
    public function group(string $label, array $actions, ?string $icon = null): static
    {
        $group = ActionGroup::make($actions)->label($label)->button();

        if ($icon) {
            $group->icon($icon);
        }

        return $this->add($group);
    }

    /** @param array<Action> $actions */
    public function createMenu(string $resource, array $actions = [], bool $openInNewTab = false): static
    {
        $model = $resource::getModelLabel();
        $create = CreateRecordAction::make($resource, "Create {$model}", $openInNewTab);

        return $this->add(ActionGroup::make([
            static::describe($create, "Start a new {$model} from scratch"),
            ...$actions,
        ])
            ->label(new HtmlString('<span class="fi-action-bar-menu-label">' . e("New {$model}") . '</span>'))
            ->icon('heroicon-o-folder-plus')
            ->button()
            ->dropdownPlacement('bottom-start')
            ->dropdownWidth('sm')
            ->extraAttributes(['class' => 'fi-action-bar-menu fi-action-bar-divider-after']));
    }

    public static function describe(Action $action, string $description): Action
    {
        $label = e($action->getLabel());
        $description = e($description);

        return $action->label(new HtmlString(
            "<span class=\"fi-action-bar-menu-title\">{$label}</span><small class=\"fi-action-bar-menu-description\">{$description}</small>"
        ));
    }

    /** @return array<Action | ActionGroup> */
    public function getActions(): array
    {
        return $this->actions;
    }
}
