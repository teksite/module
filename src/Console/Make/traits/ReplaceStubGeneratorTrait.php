<?php

namespace Teksite\Module\Console\Make\traits;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use LogicException;
use Symfony\Component\Finder\Finder;

trait ReplaceStubGeneratorTrait
{
    /**
     * Cache for model lookups to avoid repeated filesystem scans.
     */
    private array $modelCache = [];

    private ?array $availableModelsCache = null;

    private ?array $possibleEventsCache = null;

    /**
     * Get possible events (with caching).
     */
    protected function possibleEvents(): array
    {
        if ($this->possibleEventsCache !== null) {
            return $this->possibleEventsCache;
        }

        $eventPath = $this->module_path($this->getModuleInput(), 'app/Events', true);

        if (! is_dir($eventPath)) {
            $this->possibleEventsCache = [];

            return $this->possibleEventsCache;
        }

        $this->possibleEventsCache = (new Collection(Finder::create()->files()->depth(0)->in($eventPath)))
            ->map(fn ($file) => $file->getBasename('.php'))
            ->sort()
            ->values()
            ->all();

        return $this->possibleEventsCache;
    }

    /**
     * Find available models (with caching).
     */
    protected function findAvailableModels(): array
    {
        if ($this->availableModelsCache !== null) {
            return $this->availableModelsCache;
        }

        $modelPath = $this->module_path($this->getModuleInput(), 'app/Models', true);

        if (! is_dir($modelPath)) {
            $this->availableModelsCache = [];

            return $this->availableModelsCache;
        }

        $this->availableModelsCache = (new Collection(Finder::create()->files()->depth(0)->in($modelPath)))
            ->map(fn ($file) => $file->getBasename('.php'))
            ->sort()
            ->values()
            ->all();

        return $this->availableModelsCache;
    }

    /**
     * Qualify model class name.
     */
    protected function qualifyModel(string $class, ?string $term = null, bool $check = false): ?string
    {
        if (preg_match('/^[A-Za-z0-9_\\\\\/]+$/', $class) !== 1) {
            throw new \InvalidArgumentException('The model name may only contain letters, digits, "_" and namespace separators.');
        }

        $cacheKey = "{$class}|{$term}|{$check}";

        if (isset($this->modelCache[$cacheKey])) {
            return $this->modelCache[$cacheKey];
        }

        $modelNamespace = $this->guessModel($class, $term);
        if ($check && ! class_exists($modelNamespace)) {
            $answer = $this->choice(
                'The related model class does not exist. Do you want to continue?',
                [
                    'y' => 'yes without making a relative model',
                    'n' => 'no need to proceed',
                    'm' => 'yes and make relative model'],
                'y');

            if ($answer === 'n') {
                throw new \RuntimeException('Aborted: the related model class does not exist.');
            }

            if ($answer === 'm') {
                // The registered command name is "module:make-model".
                $this->call('module:make-model', ['name' => $this->filename, 'module' => $this->getModuleInput()]);
                $modelNamespace = module_namespace($this->getModuleInput()).'\\App\\Models\\'.$this->filename;
            }
        }

        $this->modelCache[$cacheKey] = $modelNamespace;

        return $modelNamespace;
    }

    /**
     * Guess the model name.
     */
    protected function guessModel(string $name, ?string $term = null): string
    {
        $model = $this->extractModelName($name, $term);
        $model = normalizeSlashNamespace($model);

        return $this->applyModelNamespace($model);
    }

    /**
     * Extract model name from input.
     */
    private function extractModelName(string $name, ?string $term = null): string
    {
        if ($term && str_ends_with($name, $term)) {
            return substr($name, 0, -strlen($term));
        }

        return $name;
    }

    /**
     * Apply appropriate namespace to model.
     *
     * @throws \Exception
     */
    private function applyModelNamespace(string $model): string
    {
        $stewardNamespace = steward_namespace();
        $rootStewardPattern = $stewardNamespace.'\\App\\Models\\';
        $stewardBasePattern = 'Steward\\App\\Models\\';
        $modulesAppModelsPattern = '/^([^\\\\]+)\\\\App\\\\Modules\\\\(.+)$/';

        if (Str::startsWith($model, $rootStewardPattern)) {
            return $model;
        }

        if (Str::startsWith($model, $stewardBasePattern)) {
            $model = Str::replaceFirst($stewardBasePattern, '', $model);

            return 'Lareon\\'.$model;
        }

        if (preg_match('/^Lareon\\\\Modules\\\\([^\\\\]+)\\\\App\\\\Modules\\\\(.+)$/', $model)) {
            return $model;
        }

        if (preg_match($modulesAppModelsPattern, $model)) {
            return 'Lareon\\Modules\\'.$model;
        }

        if (Str::startsWith($model, 'App\\Models\\')) {
            return $model;
        }

        return $this->module_namespace($this->getModuleInput()).'\\App\\Models\\'.$model;
    }

    /**
     * Get model replacements array.
     */
    protected function modelNameReplaces(?string $term = null, bool $check = false): array
    {
        [$modelNamespace, $model] = $this->getModel($term, $check);
        $modelVariable = lcfirst($model);

        return [
            '{{ model }}' => $model,
            '{{model}}' => $model,
            '{{ modelVariable }}' => $modelVariable,
            '{{modelVariable}}' => $modelVariable,
            '{{ namespacedModel }}' => $modelNamespace,
            '{{namespacedModel}}' => $modelNamespace,
        ];
    }

    /**
     * Get model information.
     */
    protected function getModel(?string $term = null, bool $check = false): array
    {
        $modelNamespace = $this->qualifyModel($this->option('model'), $term, $check);
        $model = class_basename($modelNamespace);

        return [$modelNamespace, $model];
    }

    /**
     * Get user model replacements.
     */
    protected function userNameReplaces(): array
    {
        $userModelNamespace = $this->userProviderModel();
        $userClassName = class_basename($userModelNamespace);

        return [
            '{{ namespacedUserModel }}' => $userModelNamespace,
            '{{namespacedUserModel}}' => $userModelNamespace,
            '{{ user }}' => $userClassName,
            '{{user}}' => $userClassName,
            '$user' => '$'.Str::camel($userClassName),
        ];
    }

    /**
     * Get the user provider model.
     */
    protected function userProviderModel(): ?string
    {
        $config = $this->laravel['config'];
        $guard = $config->get('auth.defaults.guard');

        $guardProvider = $config->get("auth.guards.{$guard}.provider");

        if (is_null($guardProvider)) {
            throw new LogicException("The [{$guard}] guard is not defined in your 'auth' configuration file.");
        }

        return $config->get("auth.providers.{$guardProvider}.model", 'App\\Models\\User');
    }
}
