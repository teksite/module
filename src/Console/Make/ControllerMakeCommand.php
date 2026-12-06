<?php

namespace Teksite\Module\Console\Make;

use Exception;
use InvalidArgumentException;
use Symfony\Component\Console\Input\InputOption;
use Teksite\Module\Console\GeneratorModuleCommand;

class ControllerMakeCommand extends GeneratorModuleCommand
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'module:make-controller';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new controller class in modules or steward';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected string $type = 'Controller';

    /**
     * Get the stub file for the generator.
     *
     * @return string
     * @throws Exception
     */
    protected function getStub(): string
    {
        $stub = null;

        if ($type = $this->option('type')) {
            if (!is_string($type) || preg_match('/^[A-Za-z]+(\.[A-Za-z]+)*$/', $type) !== 1) {
                throw new InvalidArgumentException('The --type option may only contain letters and dots.');
            }

            $stub = "stubs/controller/controller.{$type}.stub";
        } elseif ($this->option('parent')) {
            $stub = $this->option('singleton')
                ? 'stubs/controller/controller.nested.singleton.stub'
                : 'stubs/controller/controller.nested.stub';
        } elseif ($this->option('model')) {
            $stub = 'stubs/controller/controller.model.stub';
        } elseif ($this->option('invokable')) {
            $stub = 'stubs/controller/controller.invokable.stub';
        } elseif ($this->option('singleton')) {
            $stub = 'stubs/controller/controller.singleton.stub';
        } elseif ($this->option('resource')) {
            $stub = 'stubs/controller/controller.stub';
        }

        if ($this->option('api') && is_null($stub)) {
            $stub = 'stubs/controller/controller.api.stub';
        } elseif ($this->option('api') && !is_null($stub) && !$this->option('invokable')) {
            $stub = str_replace('.stub', '.api.stub', $stub);
        }

        $stub ??= 'stubs/controller/controller.plain.stub';

        return $this->resolveStubPath($stub);
    }

    protected function path(): string
    {
        return 'app/Http/Controllers';
    }

    /**
     * set replacements
     *
     * @return array [string $searchable , string $replace ]
     * @throws Exception
     */
    protected function replacements(): array
    {
        $replace = [];

        if ($this->option('parent')) $replace = $this->buildParentReplacements();

        if ($this->option('model'))$replace = array_merge($replace, $this->modelNameReplaces('controller', true));

        if ($this->option('creatable')) $replace['abort(404);'] = '//';

        $baseControllerExists = file_exists($this->module_path($this->getModuleInput(), 'app/Http/Controllers/Controller.php', true));

        if ($baseControllerExists) {
            $replace["{{ rootNamespace }}"] = $this->module_namespace($this->getModuleInput(), 'App\\');
        } else {
            $replace[' extends Controller'] = '';
            $replace["use {{ rootNamespace }}Http\Controllers\Controller;\n"] = '';
            $replace["use {{ rootNamespace }}\\Http\\Controllers\\Controller;\n"] = '';
        }

        $requestBase = $replace['{{ model }}'] ?? preg_replace('/Controller$/', '', (string)$this->filename);

        return array_merge($replace, $this->buildFormRequestReplacements($replace, $requestBase));
    }

    /**
     * Get the console command arguments.
     *
     * @return array
     */
    protected function getOptions(): array
    {
        return [
            ['api', null, InputOption::VALUE_NONE, 'Exclude the create and edit methods from the controller'],
            ['type', null, InputOption::VALUE_REQUIRED, 'Manually specify the controller stub file to use'],
            ['force', null, InputOption::VALUE_NONE, 'Create the class even if the controller already exists'],
            ['invokable', 'i', InputOption::VALUE_NONE, 'Generate a single method, invokable controller class'],
            ['model', 'm', InputOption::VALUE_OPTIONAL, 'Generate a resource controller for the given model'],
            ['parent', 'p', InputOption::VALUE_OPTIONAL, 'Generate a nested resource controller class'],
            ['resource', 'r', InputOption::VALUE_NONE, 'Generate a resource controller class'],
            ['requests', 'R', InputOption::VALUE_NONE, 'Generate FormRequest classes for store and update'],
            ['singleton', 's', InputOption::VALUE_NONE, 'Generate a singleton resource controller class'],
            ['creatable', null, InputOption::VALUE_NONE, 'Indicate that a singleton resource should be creatable'],
        ];
    }

    /**
     * Qualify a model name given on the command line.
     *
     * @throws InvalidArgumentException
     */
    protected function parseModel(string $model): string
    {
        if (preg_match('([^A-Za-z0-9_/\\\\])', $model) === 1) {
            throw new InvalidArgumentException('Model name contains invalid characters.');
        }

        return (string)$this->qualifyModel($model);
    }

    protected function buildParentReplacements(): array
    {
        $parentModelClass = $this->parseModel((string)$this->option('parent'));

        if (!class_exists($parentModelClass) &&
            $this->confirm("A {$parentModelClass} model does not exist. Do you want to generate it?", true)) {
            $this->call('module:make-model', ['name' => class_basename($parentModelClass), 'module' => $this->getModuleInput()]);
        }

        return [
            'ParentDummyFullModelClass'   => $parentModelClass,
            '{{ namespacedParentModel }}' => $parentModelClass,
            '{{namespacedParentModel}}'   => $parentModelClass,
            'ParentDummyModelClass'       => class_basename($parentModelClass),
            '{{ parentModel }}'           => class_basename($parentModelClass),
            '{{parentModel}}'             => class_basename($parentModelClass),
            'ParentDummyModelVariable'    => lcfirst(class_basename($parentModelClass)),
            '{{ parentModelVariable }}'   => lcfirst(class_basename($parentModelClass)),
            '{{parentModelVariable}}'     => lcfirst(class_basename($parentModelClass)),
        ];
    }

    /**
     * @throws Exception
     */
    protected function buildFormRequestReplacements(array $replace, $modelClass): array
    {
        [$namespace, $storeRequestClass, $updateRequestClass] = ['Illuminate\\Http', 'Request', 'Request',];

        if ($this->option('requests')) {
            $namespace = $this->module_namespace($this->getModuleInput()).'\\App\\Http\\Requests';

            [$storeRequestClass, $updateRequestClass] = $this->generateFormRequests($modelClass,);
        }

        $namespacedRequests = $namespace.'\\'.$storeRequestClass.';';

        if ($storeRequestClass !== $updateRequestClass) {
            $namespacedRequests .= PHP_EOL.'use '.$namespace.'\\'.$updateRequestClass.';';
        }

        return array_merge($replace, [
            '{{ storeRequest }}'            => $storeRequestClass,
            '{{storeRequest}}'              => $storeRequestClass,
            '{{ updateRequest }}'           => $updateRequestClass,
            '{{updateRequest}}'             => $updateRequestClass,
            '{{ namespacedStoreRequest }}'  => $namespace.'\\'.$storeRequestClass,
            '{{namespacedStoreRequest}}'    => $namespace.'\\'.$storeRequestClass,
            '{{ namespacedUpdateRequest }}' => $namespace.'\\'.$updateRequestClass,
            '{{namespacedUpdateRequest}}'   => $namespace.'\\'.$updateRequestClass,
            '{{ namespacedRequests }}'      => $namespacedRequests,
            '{{namespacedRequests}}'        => $namespacedRequests,
        ]);
    }

    /**
     * Generate the form requests for the given model and classes.
     *
     * @param string $modelClass
     * @return array
     */
    protected function generateFormRequests(string $modelClass): array
    {
        $storeRequestClass = 'Store'.class_basename($modelClass).'Request';
        $updateRequestClass = 'Update'.class_basename($modelClass).'Request';

        $options = ['module' => $this->getModuleInput()];

        if ($this->option('api') && class_exists('Teksite\Extralaravel\Http\ApiFormRequest')) {
            $options['--api'] = true;
        }

        $this->call('module:make-request', ['name' => $storeRequestClass, ...$options]);
        $this->call('module:make-request', ['name' => $updateRequestClass, ...$options]);

        return [$storeRequestClass, $updateRequestClass];
    }
}
