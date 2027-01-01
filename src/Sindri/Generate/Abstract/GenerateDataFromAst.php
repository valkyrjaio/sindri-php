<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Generate\Abstract;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use ReflectionClass;
use ReflectionException;
use Sindri\Ast\CliRouteAttributeReader;
use Sindri\Ast\ComponentProviderReader;
use Sindri\Ast\ConfigReader;
use Sindri\Ast\Contract\CliRouteAttributeReaderContract;
use Sindri\Ast\Contract\ComponentProviderReaderContract;
use Sindri\Ast\Contract\ConfigReaderContract;
use Sindri\Ast\Contract\GrpcRouteAttributeReaderContract;
use Sindri\Ast\Contract\HttpRouteAttributeReaderContract;
use Sindri\Ast\Contract\HttpRouteParameterReaderContract;
use Sindri\Ast\Contract\ListenerAttributeReaderContract;
use Sindri\Ast\Contract\ListenerProviderReaderContract;
use Sindri\Ast\Contract\QueueRouteAttributeReaderContract;
use Sindri\Ast\Contract\RouteProviderReaderContract;
use Sindri\Ast\Contract\ServiceProviderReaderContract;
use Sindri\Ast\Data\HttpParameterData;
use Sindri\Ast\Data\HttpRouteData;
use Sindri\Ast\Data\Result\ComponentProviderResult;
use Sindri\Ast\Data\Result\ConfigResult;
use Sindri\Ast\GrpcRouteAttributeReader;
use Sindri\Ast\HttpRouteAttributeReader;
use Sindri\Ast\HttpRouteParameterReader;
use Sindri\Ast\ListenerAttributeReader;
use Sindri\Ast\ListenerProviderReader;
use Sindri\Ast\QueueRouteAttributeReader;
use Sindri\Ast\RouteProviderReader;
use Sindri\Ast\ServiceProviderReader;
use Sindri\Constant\SindriInfo;
use Sindri\Generator\Ast\Cli\AstCliDataFileGenerator;
use Sindri\Generator\Ast\Container\AstContainerDataFileGenerator;
use Sindri\Generator\Ast\Event\AstEventDataFileGenerator;
use Sindri\Generator\Ast\Grpc\AstGrpcDataFileGenerator;
use Sindri\Generator\Ast\Http\AstHttpDataFileGenerator;
use Sindri\Generator\Ast\Queue\AstQueueDataFileGenerator;
use Sindri\Generator\Cli\Contract\CliDataFileGeneratorContract;
use Sindri\Generator\Container\Contract\ContainerDataFileGeneratorContract;
use Sindri\Generator\Enum\GenerateStatus;
use Sindri\Generator\Event\Contract\EventDataFileGeneratorContract;
use Sindri\Generator\Grpc\Contract\GrpcDataFileGeneratorContract;
use Sindri\Generator\Http\Contract\HttpDataFileGeneratorContract;
use Sindri\Generator\Queue\Contract\QueueDataFileGeneratorContract;
use Sindri\Throwable\Exception\SindriProviderCycleException;
use Valkyrja\Cli\Interaction\Formatter\ErrorFormatter;
use Valkyrja\Cli\Interaction\Formatter\HighlightedTextFormatter;
use Valkyrja\Cli\Interaction\Formatter\SuccessFormatter;
use Valkyrja\Cli\Interaction\Formatter\WarningFormatter;
use Valkyrja\Cli\Interaction\Message\Header;
use Valkyrja\Cli\Interaction\Message\Message;
use Valkyrja\Cli\Interaction\Message\NewLine;
use Valkyrja\Cli\Interaction\Output\Contract\OutputContract;
use Valkyrja\Cli\Interaction\Output\Factory\Contract\OutputFactoryContract;
use Valkyrja\Cli\Routing\Data\Contract\RouteContract;
use Valkyrja\Http\Message\Enum\RequestMethod;
use Valkyrja\Http\Routing\Data\Contract\DynamicRouteContract;
use Valkyrja\Http\Routing\Data\DynamicRoute;
use Valkyrja\Http\Routing\Data\Parameter;

use function array_any;
use function array_keys;
use function count;
use function is_a;
use function is_file;
use function rtrim;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;

abstract class GenerateDataFromAst
{
    public function __construct(
        protected OutputFactoryContract $outputFactory,
        protected RouteContract $route,
        protected string $title = 'Generating Data',
        protected ConfigReaderContract $configReader = new ConfigReader(),
        protected ComponentProviderReaderContract $componentProviderReader = new ComponentProviderReader(),
        protected RouteProviderReaderContract $routeProviderReader = new RouteProviderReader(),
        protected ListenerProviderReaderContract $listenerProviderReader = new ListenerProviderReader(),
        protected ServiceProviderReaderContract $serviceProviderReader = new ServiceProviderReader(),
        protected CliRouteAttributeReaderContract $cliRouteAttributeReader = new CliRouteAttributeReader(),
        protected HttpRouteAttributeReaderContract $httpRouteAttributeReader = new HttpRouteAttributeReader(),
        protected QueueRouteAttributeReaderContract $queueRouteAttributeReader = new QueueRouteAttributeReader(),
        protected GrpcRouteAttributeReaderContract $grpcRouteAttributeReader = new GrpcRouteAttributeReader(),
        protected ListenerAttributeReaderContract $listenerAttributeReader = new ListenerAttributeReader(),
        protected ContainerDataFileGeneratorContract $containerGenerator = new AstContainerDataFileGenerator(),
        protected EventDataFileGeneratorContract $eventGenerator = new AstEventDataFileGenerator(),
        protected CliDataFileGeneratorContract $cliGenerator = new AstCliDataFileGenerator(),
        protected HttpDataFileGeneratorContract $httpGenerator = new AstHttpDataFileGenerator(),
        protected QueueDataFileGeneratorContract $queueGenerator = new AstQueueDataFileGenerator(),
        protected GrpcDataFileGeneratorContract $grpcGenerator = new AstGrpcDataFileGenerator(),
        protected HttpRouteParameterReaderContract $httpRouteParameterReader = new HttpRouteParameterReader(),
    ) {
    }

    /**
     * Generate the data.
     */
    protected function generateData(): OutputContract
    {
        $output = $this->getOutput();
        $config = $this->configReader->readFile($this->getConfigFilePath());

        $providers = $this->walkComponentProviders($config);

        $output = $this->generateContainerData($providers->serviceProviders, $config, $output);
        $output = $this->generateEventData($providers->listenerProviders, $config, $output);
        $output = $this->generateCliData($providers->cliRouteProviders, $config, $output);
        $output = $this->generateHttpData($providers->httpRouteProviders, $config, $output);
        $output = $this->generateQueueData($providers->queueRouteProviders, $config, $output);
        $output = $this->generateGrpcData($providers->grpcRouteProviders, $config, $output);

        return $output->withAddedMessages(new NewLine());
    }

    /**
     * Get the output.
     */
    protected function getOutput(): OutputContract
    {
        return $this->outputFactory
            ->createOutput()
            ->withAddedMessages(
                new Header('Sindri', SindriInfo::VERSION, $this->route, SindriInfo::ICON),
                new NewLine(),
                new NewLine(),
                new Message("$this->title:", new HighlightedTextFormatter()),
                new NewLine(),
                new NewLine(),
            )
            ->writeMessages();
    }

    /**
     * Walk the component provider tree and collect all provider class lists.
     *
     * Each entry in $config->providers is fully expanded before moving to the
     * next, so the declaration order in the config controls the order providers
     * appear in the result. A provider registers each time the tree names it.
     *
     * @throws SindriProviderCycleException When a provider names itself through its dependencies
     */
    protected function walkComponentProviders(ConfigResult $config): ComponentProviderResult
    {
        $result = new ComponentProviderResult();
        $path   = [];

        foreach ($config->providers as $providerClass) {
            $result = $result->merge($this->walkProvider($providerClass, $config, $path));
        }

        return $result;
    }

    /**
     * Recursively expand a single component provider.
     *
     * Sub-components are expanded inline in the order they are declared, then
     * the current provider's own lists are appended. The caller controls load
     * order entirely through the config — this method imposes no additional rules.
     *
     * @param array<string, true> $path The providers on the path from the config to this provider
     *
     * @throws SindriProviderCycleException When a provider names itself through its dependencies
     */
    protected function walkProvider(string $providerClass, ConfigResult $config, array &$path): ComponentProviderResult
    {
        $path[$providerClass] = true;

        try {
            $filePath = $this->fqnToFilePath($providerClass, $config->namespace, $config->dir);

            if ($filePath === '' || ! is_file($filePath)) {
                return new ComponentProviderResult();
            }

            $providerResult = $this->componentProviderReader->readFile($filePath);

            $aggregated = new ComponentProviderResult();

            foreach ($providerResult->componentProviders as $subProvider) {
                if (isset($path[$subProvider])) {
                    throw new SindriProviderCycleException($subProvider, array_keys($path), $filePath);
                }

                $aggregated = $aggregated->merge($this->walkProvider($subProvider, $config, $path));
            }

            return $aggregated->merge($providerResult);
        } finally {
            unset($path[$providerClass]);
        }
    }

    /**
     * Derive a file path from a fully-qualified class name.
     *
     * For classes within the app namespace, uses PSR-4 derivation from $srcDir.
     * For vendor/framework classes outside the app namespace, falls back to
     * ReflectionClass::getFileName() so their publishers() maps can be scanned too.
     */
    protected function fqnToFilePath(string $fqn, string $namespace, string $srcDir): string
    {
        if (str_starts_with($fqn, $namespace . '\\')) {
            $relative = substr($fqn, strlen($namespace) + 1);

            return rtrim($srcDir, '/') . '/' . str_replace('\\', '/', $relative) . '.php';
        }

        try {
            /** @psalm-suppress ArgumentTypeCoercion @phpstan-ignore argument.type */
            $file = new ReflectionClass($fqn)->getFileName();

            return $file !== false ? $file : '';
        } catch (ReflectionException) {
            return '';
        }
    }

    /**
     * Generate the container data file.
     *
     * Reads each service provider's publishers() map via AST, merges all maps together,
     * and writes a ContainerData subclass containing only callbacks with ::class syntax.
     *
     * @param class-string[] $serviceProviders
     */
    protected function generateContainerData(array $serviceProviders, ConfigResult $config, OutputContract $output): OutputContract
    {
        $output = $output->withAddedMessages(
            new Message('Generating Container Data......................'),
        )->writeMessages();

        $publishers = [];

        foreach ($serviceProviders as $providerClass) {
            $filePath = $this->fqnToFilePath($providerClass, $config->namespace, $config->dir);

            if ($filePath === '' || ! is_file($filePath)) {
                continue;
            }

            $result     = $this->serviceProviderReader->readFile($filePath);
            $publishers = [...$publishers, ...$result->publishers];
        }

        $status = $this->containerGenerator->generateFile(
            directory: $config->dataPath,
            className: 'AppContainerData',
            namespace: $config->dataNamespace,
            publishers: $publishers,
        );

        return $this->addMessagesForGenerateStatus($output, $status)
            ->withAddedMessages(new NewLine())
            ->writeMessages();
    }

    /**
     * Generate the event listener data file.
     *
     * @param class-string[] $listenerProviders
     */
    protected function generateEventData(array $listenerProviders, ConfigResult $config, OutputContract $output): OutputContract
    {
        $output = $output->withAddedMessages(
            new Message('Generating Event Data..........................'),
        )->writeMessages();

        $allListeners = [];

        foreach ($listenerProviders as $providerClass) {
            $filePath = $this->fqnToFilePath($providerClass, $config->namespace, $config->dir);

            if ($filePath === '' || ! is_file($filePath)) {
                continue;
            }

            $providerResult = $this->listenerProviderReader->readFile($filePath);

            foreach ($providerResult->listenerClasses as $listenerClass) {
                $listenerPath = $this->fqnToFilePath($listenerClass, $config->namespace, $config->dir);

                if ($listenerPath === '' || ! is_file($listenerPath)) {
                    continue;
                }

                $attrResult   = $this->listenerAttributeReader->readFile($listenerPath);
                $allListeners = [...$allListeners, ...$attrResult->listeners];
            }
        }

        $status = $this->eventGenerator->generateFile(
            directory: $config->dataPath,
            className: 'AppEventData',
            namespace: $config->dataNamespace,
            listeners: $allListeners,
        );

        return $this->addMessagesForGenerateStatus($output, $status)
            ->withAddedMessages(new NewLine())
            ->writeMessages();
    }

    /**
     * Generate the CLI routing data file.
     *
     * @param class-string[] $cliRouteProviders
     */
    protected function generateCliData(array $cliRouteProviders, ConfigResult $config, OutputContract $output): OutputContract
    {
        $output = $output->withAddedMessages(
            new Message('Generating Cli Routes Data.....................'),
        )->writeMessages();

        $allRoutes    = [];
        $manualRoutes = [];

        foreach ($cliRouteProviders as $providerClass) {
            $filePath = $this->fqnToFilePath($providerClass, $config->namespace, $config->dir);

            if ($filePath === '' || ! is_file($filePath)) {
                continue;
            }

            $providerResult = $this->routeProviderReader->readFile($filePath);
            $manualRoutes   = [...$manualRoutes, ...$providerResult->routes];

            foreach ($providerResult->controllerClasses as $controllerClass) {
                $controllerPath = $this->fqnToFilePath($controllerClass, $config->namespace, $config->dir);

                if ($controllerPath === '' || ! is_file($controllerPath)) {
                    continue;
                }

                $attrResult = $this->cliRouteAttributeReader->readFile($controllerPath);
                $allRoutes  = [...$allRoutes, ...$attrResult->routes];
            }
        }

        // Applied after every attribute route, the way CliRoutingServiceProvider adds them, so a
        // name collision resolves the same way.
        foreach ($manualRoutes as $routeExpr) {
            $className = $this->getManualRouteClassName($routeExpr);
            $name      = $this->getManualRouteStringArg($routeExpr, 'name', 0);

            if ($className === null || $name === null) {
                continue;
            }

            $allRoutes[$name] = $routeExpr;
        }

        $status = $this->cliGenerator->generateFile(
            directory: $config->dataPath,
            className: 'AppCliRoutingData',
            namespace: $config->dataNamespace,
            routes: $allRoutes,
        );

        return $this->addMessagesForGenerateStatus($output, $status)
            ->withAddedMessages(new NewLine())
            ->writeMessages();
    }

    /**
     * Generate the queue routing data file.
     *
     * @param class-string[] $queueRouteProviders
     */
    protected function generateQueueData(array $queueRouteProviders, ConfigResult $config, OutputContract $output): OutputContract
    {
        $output = $output->withAddedMessages(
            new Message('Generating Queue Routes Data...................'),
        )->writeMessages();

        $allRoutes    = [];
        $manualRoutes = [];

        foreach ($queueRouteProviders as $providerClass) {
            $filePath = $this->fqnToFilePath($providerClass, $config->namespace, $config->dir);

            if ($filePath === '' || ! is_file($filePath)) {
                continue;
            }

            $providerResult = $this->routeProviderReader->readFile($filePath);
            $manualRoutes   = [...$manualRoutes, ...$providerResult->routes];

            foreach ($providerResult->controllerClasses as $controllerClass) {
                $controllerPath = $this->fqnToFilePath($controllerClass, $config->namespace, $config->dir);

                if ($controllerPath === '' || ! is_file($controllerPath)) {
                    continue;
                }

                $attrResult = $this->queueRouteAttributeReader->readFile($controllerPath);
                $allRoutes  = [...$allRoutes, ...$attrResult->routes];
            }
        }

        // Applied after every attribute route, the way QueueRoutingServiceProvider adds them, so
        // a name collision resolves the same way.
        foreach ($manualRoutes as $routeExpr) {
            $className = $this->getManualRouteClassName($routeExpr);
            $name      = $this->getManualRouteStringArg($routeExpr, 'name', 0);

            if ($className === null || $name === null) {
                continue;
            }

            $allRoutes[$name] = $routeExpr;
        }

        $status = $this->queueGenerator->generateFile(
            directory: $config->dataPath,
            className: 'AppQueueRoutingData',
            namespace: $config->dataNamespace,
            routes: $allRoutes,
        );

        return $this->addMessagesForGenerateStatus($output, $status)
            ->withAddedMessages(new NewLine())
            ->writeMessages();
    }

    /**
     * Generate the HTTP routing data file.
     *
     * @param class-string[] $httpRouteProviders
     */
    protected function generateHttpData(array $httpRouteProviders, ConfigResult $config, OutputContract $output): OutputContract
    {
        $output = $output->withAddedMessages(
            new Message('Generating Http Routes Data....................'),
        )->writeMessages();

        $allRoutes    = [];
        $allRouteData = [];
        $manualRoutes = [];

        foreach ($httpRouteProviders as $providerClass) {
            $filePath = $this->fqnToFilePath($providerClass, $config->namespace, $config->dir);

            if ($filePath === '' || ! is_file($filePath)) {
                continue;
            }

            $providerResult = $this->routeProviderReader->readFile($filePath);
            $manualRoutes   = [...$manualRoutes, ...$providerResult->routes];

            foreach ($providerResult->controllerClasses as $controllerClass) {
                $controllerPath = $this->fqnToFilePath($controllerClass, $config->namespace, $config->dir);

                if ($controllerPath === '' || ! is_file($controllerPath)) {
                    continue;
                }

                $attrResult   = $this->httpRouteAttributeReader->readFile($controllerPath);
                $allRoutes    = [...$allRoutes, ...$attrResult->routes];
                $allRouteData = [...$allRouteData, ...$attrResult->routeData];
            }
        }

        // Applied after every attribute route, the way HttpRoutingServiceProvider adds them, so
        // a name collision resolves the same way.
        foreach ($manualRoutes as $routeExpr) {
            $className = $this->getManualRouteClassName($routeExpr);

            if ($className === null) {
                continue;
            }

            $isDynamic = $className === DynamicRoute::class;

            // Another dynamic route class, such as the attribute, can order its arguments differently.
            if (! $isDynamic && is_a($className, DynamicRouteContract::class, true)) {
                continue;
            }

            $path           = $this->getManualRouteStringArg($routeExpr, 'path', 0);
            $name           = $this->getManualRouteStringArg($routeExpr, 'name', 1);
            $requestMethods = $this->getManualRouteRequestMethods($routeExpr, $isDynamic ? 5 : 3);
            $regex          = $isDynamic ? $this->getManualRouteStringArg($routeExpr, 'regex', 2) : '';
            $parameters     = $isDynamic ? $this->getManualRouteParameters($routeExpr) : [];

            if ($path === null || $name === null || $requestMethods === null || $regex === null || $parameters === null) {
                continue;
            }

            $allRoutes[$name]    = $routeExpr;
            $allRouteData[$name] = new HttpRouteData(
                path: $path,
                name: $name,
                requestMethods: $requestMethods,
                isDynamic: $isDynamic,
                parameters: $parameters,
                regex: $regex,
            );
        }

        $status = $this->httpGenerator->generateFile(
            directory: $config->dataPath,
            className: 'AppHttpRoutingData',
            namespace: $config->dataNamespace,
            routes: $allRoutes,
            routeData: $allRouteData,
        );

        return $this->addMessagesForGenerateStatus($output, $status)
            ->withAddedMessages(new NewLine())
            ->writeMessages();
    }

    /**
     * Read the name of the class a manual route construction builds, or null when it names none
     * statically, as `new ($class)()` does.
     */
    protected function getManualRouteClassName(New_ $routeExpr): string|null
    {
        return $routeExpr->class instanceof Name ? $routeExpr->class->toString() : null;
    }

    /**
     * Read a string literal constructor argument of a manual route, by name or by position, or
     * null when the argument is absent or holds no literal.
     */
    protected function getManualRouteStringArg(New_ $routeExpr, string $name, int $position): string|null
    {
        $value = $routeExpr->getArg($name, $position)?->value;

        return $value instanceof String_ ? $value->value : null;
    }

    /**
     * Read the parameters of a manual dynamic route, or null when one of them is unreadable.
     *
     * @return HttpParameterData[]|null
     */
    protected function getManualRouteParameters(New_ $routeExpr): array|null
    {
        $value = $routeExpr->getArg('parameters', 3)?->value;

        if (! $value instanceof Array_) {
            return null;
        }

        foreach ($value->items as $item) {
            if (! $this->isReadableManualRouteParameter($item?->value)) {
                return null;
            }
        }

        $parameters = $this->httpRouteParameterReader->updateParameters(
            args: [new Arg(value: $value, name: new Identifier('parameters'))],
            method: new ClassMethod('getRoutes'),
            useMap: [],
            namespace: '',
            currentClass: '',
        );

        // The reader drops a parameter it cannot read, and the regex is wrong without it.
        return count($parameters) === count($value->items) ? $parameters : null;
    }

    /**
     * Determine whether the name and the flags of a manual route parameter are literals.
     */
    protected function isReadableManualRouteParameter(Expr|null $parameter): bool
    {
        if (! $parameter instanceof New_ || $this->getManualRouteClassName($parameter) !== Parameter::class) {
            return false;
        }

        if (array_any($parameter->getArgs(), static fn (Arg $arg): bool => $arg->unpack)) {
            return false;
        }

        $isOptional    = $parameter->getArg('isOptional', 3)?->value;
        $shouldCapture = $parameter->getArg('shouldCapture', 4)?->value;

        // The route provider reader leaves out a route that names a constant other than true, false and null.
        return $parameter->getArg('name', 0)?->value instanceof String_
            && ($isOptional === null || $isOptional instanceof ConstFetch)
            && ($shouldCapture === null || $shouldCapture instanceof ConstFetch);
    }

    /**
     * Read the request methods of a manual HTTP route as "FQN::CASE" strings, or null when the
     * argument is present and unreadable.
     *
     * @return string[]|null
     */
    protected function getManualRouteRequestMethods(New_ $routeExpr, int $position = 3): array|null
    {
        $argument = $routeExpr->getArg('requestMethods', $position);

        if ($argument === null) {
            // Route::__construct defaults to these two.
            return [
                RequestMethod::class . '::' . RequestMethod::HEAD->name,
                RequestMethod::class . '::' . RequestMethod::GET->name,
            ];
        }

        $value = $argument->value;

        if (! $value instanceof Array_) {
            // A method this reader cannot read is never guessed, because a route cached with
            // the wrong methods answers a method the application never declared.
            return null;
        }

        $requestMethods = [];

        foreach ($value->items as $item) {
            $case = $item?->value;

            // Anything but a literal case of this enum keys a path by a name no request carries.
            if (! $case instanceof ClassConstFetch
                || ! $case->class instanceof Name
                || $case->class->toString() !== RequestMethod::class
                || ! $case->name instanceof Identifier
                || $case->name->toString() === 'class'
            ) {
                return null;
            }

            $requestMethods[] = RequestMethod::class . '::' . $case->name->toString();
        }

        // An empty list gives no method, which is what the route collection registers for it.
        return $requestMethods;
    }

    /**
     * Generate the gRPC routing data file.
     *
     * @param class-string[] $grpcRouteProviders
     */
    protected function generateGrpcData(array $grpcRouteProviders, ConfigResult $config, OutputContract $output): OutputContract
    {
        $output = $output->withAddedMessages(
            new Message('Generating Grpc Routes Data....................'),
        )->writeMessages();

        $allRoutes = [];

        foreach ($grpcRouteProviders as $providerClass) {
            $filePath = $this->fqnToFilePath($providerClass, $config->namespace, $config->dir);

            if ($filePath === '' || ! is_file($filePath)) {
                continue;
            }

            $providerResult = $this->routeProviderReader->readFile($filePath);

            foreach ($providerResult->controllerClasses as $controllerClass) {
                $controllerPath = $this->fqnToFilePath($controllerClass, $config->namespace, $config->dir);

                if ($controllerPath === '' || ! is_file($controllerPath)) {
                    continue;
                }

                $attrResult = $this->grpcRouteAttributeReader->readFile($controllerPath);
                $allRoutes  = [...$allRoutes, ...$attrResult->routes];
            }
        }

        $status = $this->grpcGenerator->generateFile(
            directory: $config->dataPath,
            className: 'AppGrpcRoutingData',
            namespace: $config->dataNamespace,
            routes: $allRoutes,
        );

        return $this->addMessagesForGenerateStatus($output, $status)
            ->withAddedMessages(new NewLine())
            ->writeMessages();
    }

    /**
     * Add messages for the generate status.
     */
    protected function addMessagesForGenerateStatus(OutputContract $output, GenerateStatus $status): OutputContract
    {
        $text      = 'Failed';
        $formatter = new ErrorFormatter();

        if ($status === GenerateStatus::SUCCESS) {
            $text      = 'Success';
            $formatter = new SuccessFormatter();
        }

        if ($status === GenerateStatus::SKIPPED) {
            $text      = 'Skipped';
            $formatter = new WarningFormatter();
        }

        return $output->withAddedMessages(
            new Message($text, $formatter),
            new NewLine()
        );
    }

    /**
     * Get the path to the application config file.
     */
    abstract protected function getConfigFilePath(): string;
}
