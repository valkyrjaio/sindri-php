<?php

declare(strict_types=1);

/*
 * This file is part of the Sindri package.
 *
 * Copyright (c) 2016-present Melech Mizrachi
 *
 * Released under the MIT License. See LICENSE.md for details.
 */

namespace Sindri\Ast;

use Override;
use PhpParser\Node\Attribute;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Stmt\ClassMethod;
use Sindri\Ast\Abstract\AstReader;
use Sindri\Ast\Contract\HttpRouteMiddlewareReaderContract;
use Sindri\Ast\Data\HttpRouteData;
use Valkyrja\Http\Message\Enum\RequestMethod as RequestMethodEnum;
use Valkyrja\Http\Middleware\Contract\ResponseSentMiddlewareContract;
use Valkyrja\Http\Middleware\Contract\RouteDispatchedMiddlewareContract;
use Valkyrja\Http\Middleware\Contract\RouteMatchedMiddlewareContract;
use Valkyrja\Http\Middleware\Contract\SendingResponseMiddlewareContract;
use Valkyrja\Http\Middleware\Contract\ThrowableCaughtMiddlewareContract;
use Valkyrja\Http\Routing\Attribute\Route\Middleware;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Any;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Connect;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Delete;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Get;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Head;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Options;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Patch;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Post;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Put;
use Valkyrja\Http\Routing\Attribute\Route\RequestMethod\Trace;
use Valkyrja\Http\Routing\Attribute\Route\RequestStruct;
use Valkyrja\Http\Routing\Attribute\Route\ResponseStruct;

use function array_map;
use function array_unique;
use function array_values;
use function is_a;
use function is_string;

/**
 * Reads middleware, request methods, and struct attributes for HTTP routes, and builds
 * their corresponding AST expressions.
 *
 * Extracted from HttpRouteAttributeReader to keep each class under the
 * complexity threshold; injected as a constructor argument.
 */
class HttpRouteMiddlewareReader extends AstReader implements HttpRouteMiddlewareReaderContract
{
    /** @var array<class-string, list<RequestMethodEnum>> The request methods that each attribute without an argument adds */
    protected const array SHORT_ATTRIBUTES = [
        Any::class     => [
            RequestMethodEnum::CONNECT,
            RequestMethodEnum::DELETE,
            RequestMethodEnum::GET,
            RequestMethodEnum::HEAD,
            RequestMethodEnum::OPTIONS,
            RequestMethodEnum::PATCH,
            RequestMethodEnum::POST,
            RequestMethodEnum::PUT,
            RequestMethodEnum::TRACE,
        ],
        Connect::class => [RequestMethodEnum::CONNECT],
        Delete::class  => [RequestMethodEnum::DELETE],
        Get::class     => [RequestMethodEnum::GET],
        Head::class    => [RequestMethodEnum::HEAD],
        Options::class => [RequestMethodEnum::OPTIONS],
        Patch::class   => [RequestMethodEnum::PATCH],
        Post::class    => [RequestMethodEnum::POST],
        Put::class     => [RequestMethodEnum::PUT],
        Trace::class   => [RequestMethodEnum::TRACE],
    ];

    #[Override]
    public function extractInlineRequestMethods(
        array $args,
        array $useMap,
        string $namespace,
        string $currentClass,
    ): array {
        $requestMethodsExpr = $this->getAttrArg($args, 'requestMethods', 3);

        // An empty list adds no default, so the method attributes alone decide. An absent or unreadable one takes it.
        if (! $requestMethodsExpr instanceof Array_) {
            return [
                $this->getRequestMethodCase(RequestMethodEnum::HEAD),
                $this->getRequestMethodCase(RequestMethodEnum::GET),
            ];
        }

        return $this->extractClassListFromArrayExpr($requestMethodsExpr, $useMap, $namespace, $currentClass);
    }

    #[Override]
    public function updateRequestMethods(
        array $requestMethods,
        ClassMethod $method,
        array $useMap,
        string $namespace,
        string $currentClass,
    ): array {
        foreach ($method->attrGroups as $group) {
            foreach ($group->attrs as $attr) {
                $requestMethods = [
                    ...$requestMethods,
                    ...$this->extractRequestMethods($attr, $useMap, $namespace, $currentClass),
                ];
            }
        }

        return array_values(array_unique($requestMethods));
    }

    #[Override]
    public function updateMiddleware(
        ClassMethod $method,
        array $useMap,
        string $namespace,
        string $currentClass,
        array $routeMatchedMiddleware,
        array $routeDispatchedMiddleware,
        array $throwableCaughtMiddleware,
        array $sendingResponseMiddleware,
        array $responseSentMiddleware,
    ): array {
        foreach ($this->findAttributesOnNode($method, Middleware::class, $useMap, $namespace) as $attr) {
            $mwFqn = $this->extractExprValue($this->getAttrArg($attr->args, 'name', 0), $useMap, $namespace, $currentClass);

            if (! is_string($mwFqn) || $mwFqn === '') {
                continue;
            }

            [
                $routeMatchedMiddleware,
                $routeDispatchedMiddleware,
                $throwableCaughtMiddleware,
                $sendingResponseMiddleware,
                $responseSentMiddleware,
            ] = $this->classifyMiddleware($mwFqn, $routeMatchedMiddleware, $routeDispatchedMiddleware, $throwableCaughtMiddleware, $sendingResponseMiddleware, $responseSentMiddleware);
        }

        return [$routeMatchedMiddleware, $routeDispatchedMiddleware, $throwableCaughtMiddleware, $sendingResponseMiddleware, $responseSentMiddleware];
    }

    #[Override]
    public function updateRequestStruct(
        ClassMethod $method,
        array $useMap,
        string $namespace,
        string $currentClass,
    ): string|null {
        foreach ($this->findAttributesOnNode($method, RequestStruct::class, $useMap, $namespace) as $attr) {
            $value = $this->extractExprValue($this->getAttrArg($attr->args, 'struct', 0), $useMap, $namespace, $currentClass);

            if (is_string($value) && $value !== '') {
                /** @var class-string */
                return $value;
            }
        }

        return null;
    }

    #[Override]
    public function updateResponseStruct(
        ClassMethod $method,
        array $useMap,
        string $namespace,
        string $currentClass,
    ): string|null {
        foreach ($this->findAttributesOnNode($method, ResponseStruct::class, $useMap, $namespace) as $attr) {
            $value = $this->extractExprValue($this->getAttrArg($attr->args, 'struct', 0), $useMap, $namespace, $currentClass);

            if (is_string($value) && $value !== '') {
                /** @var class-string */
                return $value;
            }
        }

        return null;
    }

    #[Override]
    public function buildRouteMiddlewareArgs(HttpRouteData $data): array
    {
        $args = [];

        if ($data->routeMatchedMiddleware !== []) {
            $args[] = $this->buildNamedArg('routeMatchedMiddleware', $this->buildClassArrayExpr($data->routeMatchedMiddleware));
        }

        if ($data->routeDispatchedMiddleware !== []) {
            $args[] = $this->buildNamedArg('routeDispatchedMiddleware', $this->buildClassArrayExpr($data->routeDispatchedMiddleware));
        }

        if ($data->throwableCaughtMiddleware !== []) {
            $args[] = $this->buildNamedArg('throwableCaughtMiddleware', $this->buildClassArrayExpr($data->throwableCaughtMiddleware));
        }

        if ($data->sendingResponseMiddleware !== []) {
            $args[] = $this->buildNamedArg('sendingResponseMiddleware', $this->buildClassArrayExpr($data->sendingResponseMiddleware));
        }

        if ($data->responseSentMiddleware !== []) {
            $args[] = $this->buildNamedArg('responseSentMiddleware', $this->buildClassArrayExpr($data->responseSentMiddleware));
        }

        return $args;
    }

    #[Override]
    public function buildRouteStructArgs(HttpRouteData $data): array
    {
        $args = [];

        if ($data->requestStruct !== null) {
            $args[] = $this->buildNamedArg('requestStruct', $this->buildClassConstExpr($data->requestStruct));
        }

        if ($data->responseStruct !== null) {
            $args[] = $this->buildNamedArg('responseStruct', $this->buildClassConstExpr($data->responseStruct));
        }

        return $args;
    }

    /**
     * Extract the request methods that an attribute adds to a route.
     *
     * @param array<string, string> $useMap
     *
     * @return string[]
     */
    protected function extractRequestMethods(
        Attribute $attr,
        array $useMap,
        string $namespace,
        string $currentClass,
    ): array {
        $attributeClass = $this->nameToFqn($attr->name, $useMap, $namespace);

        if ($attributeClass !== RequestMethod::class) {
            return array_map($this->getRequestMethodCase(...), self::SHORT_ATTRIBUTES[$attributeClass] ?? []);
        }

        $requestMethods = [];

        foreach ($attr->args as $arg) {
            $value = $this->extractExprValue($arg->value, $useMap, $namespace, $currentClass);

            if (is_string($value) && $value !== '') {
                $requestMethods[] = $value;
            }
        }

        return $requestMethods;
    }

    /**
     * Get the case reference that the generated file names a request method by.
     */
    protected function getRequestMethodCase(RequestMethodEnum $requestMethod): string
    {
        return RequestMethodEnum::class . '::' . $requestMethod->name;
    }

    /**
     * Classify a single middleware FQN into the appropriate list(s) based on implemented contracts.
     *
     * @param class-string[] $routeMatchedMiddleware
     * @param class-string[] $routeDispatchedMiddleware
     * @param class-string[] $throwableCaughtMiddleware
     * @param class-string[] $sendingResponseMiddleware
     * @param class-string[] $responseSentMiddleware
     *
     * @return array{class-string[], class-string[], class-string[], class-string[], class-string[]}
     */
    protected function classifyMiddleware(
        string $mwFqn,
        array $routeMatchedMiddleware,
        array $routeDispatchedMiddleware,
        array $throwableCaughtMiddleware,
        array $sendingResponseMiddleware,
        array $responseSentMiddleware,
    ): array {
        if (is_a($mwFqn, RouteMatchedMiddlewareContract::class, true)) {
            $routeMatchedMiddleware[] = $mwFqn;
        }

        if (is_a($mwFqn, RouteDispatchedMiddlewareContract::class, true)) {
            $routeDispatchedMiddleware[] = $mwFqn;
        }

        if (is_a($mwFqn, ThrowableCaughtMiddlewareContract::class, true)) {
            $throwableCaughtMiddleware[] = $mwFqn;
        }

        if (is_a($mwFqn, SendingResponseMiddlewareContract::class, true)) {
            $sendingResponseMiddleware[] = $mwFqn;
        }

        if (is_a($mwFqn, ResponseSentMiddlewareContract::class, true)) {
            $responseSentMiddleware[] = $mwFqn;
        }

        return [$routeMatchedMiddleware, $routeDispatchedMiddleware, $throwableCaughtMiddleware, $sendingResponseMiddleware, $responseSentMiddleware];
    }
}
