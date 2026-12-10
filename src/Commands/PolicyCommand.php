<?php

namespace Binaryk\LaravelRestify\Commands;

use Illuminate\Console\GeneratorCommand;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\InputOption;

class PolicyCommand extends GeneratorCommand
{
    protected $name = 'restify:policy';

    protected $description = 'Create a new policy for a specific model.';

    protected $type = 'Policy';

    public function handle()
    {
        if (parent::handle() === false && ! $this->option('force')) {
            return false;
        }
    }

    protected function buildClass($name)
    {
        $class = $this->replaceModel(parent::buildClass($name));

        $class = $this->replaceQualifiedModel($class);

        $class = $this->replaceUserImport($class);

        return $class;
    }

    protected function replaceClass($stub, $name)
    {
        $class = str_replace($this->getNamespace($name).'\\', '', $this->guessPolicyName());

        return str_replace(['{{ class }}', '{{class}}'], $class, $stub);
    }

    /**
     * @param  string  $stub
     * @return string
     */
    protected function replaceModel($stub)
    {
        return str_replace(['{{ model }}', '{{model}}'], class_basename($this->guessQualifiedModel()), $stub);
    }

    /**
     * @param  string  $stub
     * @return string
     */
    protected function replaceQualifiedModel($stub)
    {
        return str_replace('{{ modelQualified }}', $this->guessQualifiedModel(), $stub);
    }

    /**
     * @param  string  $stub
     * @return string|null
     */
    protected function replaceUserImport($stub)
    {
        $qualifiedModel = $this->guessQualifiedModel();
        $userQualified = $this->rootNamespace().'Models\User';

        // If the model being generated is the User model, don't duplicate the import
        if ($qualifiedModel === $userQualified) {
            // Remove the entire user import line since it would be duplicate
            $stub = preg_replace('/use\s+\{\{\s*userQualified\s*\}\};\s*\n/', '', $stub);

            return $stub;
        }

        return str_replace('{{ userQualified }}', $userQualified, $stub);
    }

    protected function guessQualifiedModel(): string
    {
        $model = $this->option('model');

        if (is_string($model) && $model !== '') {
            return $this->qualifyModel($model);
        }

        $model = Str::singular(class_basename(Str::beforeLast($this->getNameInput(), 'Policy')));

        return str_replace('/', '\\', $this->rootNamespace().'Models/'.$model);
    }

    /**
     * @return string
     */
    protected function guessPolicyName()
    {
        $name = $this->getNameInput();

        if (Str::endsWith($name, 'Policy') === false) {
            $name .= 'Policy';
        }

        return $name;
    }

    protected function getPath($name)
    {
        return $this->laravel['path'].'/Policies/'.$this->guessPolicyName().'.php';
    }

    /**
     * Get the stub file for the generator.
     *
     * @return string
     */
    protected function getStub()
    {
        return __DIR__.'/stubs/policy.stub';
    }

    /**
     * Get the default namespace for the class.
     *
     * @param  string  $rootNamespace
     * @return string
     */
    protected function getDefaultNamespace($rootNamespace)
    {
        return $rootNamespace.'\Policies';
    }

    /**
     * Get the console command options.
     *
     * @return list<array{0: string, 1: string|null, 2: int, 3: string}>
     */
    protected function getOptions()
    {
        return [
            ['model', 'm', InputOption::VALUE_REQUIRED, 'The model class being protected.'],
            ['force', null, InputOption::VALUE_NONE, 'Create the class even if the model already exists.'],
        ];
    }
}
