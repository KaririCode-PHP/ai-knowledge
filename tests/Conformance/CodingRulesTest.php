<?php

declare(strict_types=1);

namespace KaririCode\AI\Knowledge\Tests\Conformance;

use KaririCode\AI\Knowledge\Tests\Support\SourceTree;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Specification §16, §18, §19.8, §29.2 and §30: how types, members, calls and tests are written. */
final class CodingRulesTest extends TestCase
{
    /** The values of a variadic parameter have no names. */
    private const array VARIADIC = ['areValid'];

    /** The methods that take SQL as their first argument: two of the connection, and two private ones that pass it on. */
    private const array TAKES_SQL = ['executeQuery', 'executeStatement', 'one', 'change'];

    #[Test]
    public function everyClassIsFinalAndImmutable(): void
    {
        foreach (SourceTree::types() as $name => $type) {
            if ($type->isInterface() || $type->isEnum()) {
                continue;
            }
            self::assertTrue($type->isFinal(), $name);
            self::assertTrue($type->isReadOnly() || $type->isSubclassOf(\Throwable::class), $name);
            foreach ($type->isReadOnly() ? [] : $type->getProperties() as $property) {
                self::assertTrue($property->isReadOnly() || $property->getDeclaringClass()->getName() !== $type->getName(), "{$name}::\${$property->getName()}");
            }
        }
    }

    #[Test]
    public function aNameSaysWhatATypeIs(): void
    {
        foreach (array_keys(SourceTree::types()) as $name) {
            self::assertDoesNotMatchRegularExpression('/(Interface|Manager|Helper|Utils?|Factory|Abstract\w+)$/', $name);
        }
    }

    #[Test]
    public function aTypeHasNoAccessorsNoMagicAndDoesNotSerializeItself(): void
    {
        foreach (SourceTree::types() as $name => $type) {
            foreach (array_keys(SourceTree::methods($type)) as $method) {
                self::assertDoesNotMatchRegularExpression(
                    '/^(__(?!construct$)|[gs]et[A-Z]|(to|from)Array$|toJson$|jsonSerialize$|(un)?serialize$)/',
                    $method,
                    $name,
                );
            }
        }
    }

    #[Test]
    public function aQuestionIsAnsweredWithYesOrNo(): void
    {
        $question = '/^(is|are|has|can|could|may|should|was|needs)[A-Z]/';

        foreach (SourceTree::types() as $name => $type) {
            foreach (SourceTree::methods($type) as $method) {
                if (1 === preg_match($question, $method->getName())) {
                    self::assertSame('bool', (string) $method->getReturnType(), "{$name}::{$method->getName()}()");
                }
            }
            foreach ($type->getProperties() as $property) {
                if (1 === preg_match($question, $property->getName())) {
                    self::assertSame('bool', (string) $property->getType(), "{$name}::\${$property->getName()}");
                }
            }
        }
    }

    /** One process serves many tenants. */
    #[Test]
    public function nothingIsKeptBetweenTwoCalls(): void
    {
        foreach (SourceTree::files('src') as $file => $code) {
            $kept = (new NodeFinder())->find(
                $this->statements($code),
                static fn(Node $node): bool => $node instanceof Node\Stmt\Static_ || $node instanceof Node\Stmt\Global_
                    || ($node instanceof Node\Stmt\Property && $node->isStatic()),
            );
            self::assertSame([], $kept, $file);
        }
    }

    /** §24: a constant holds no variable, so no value can become a part of a statement. */
    #[Test]
    public function everyStatementIsAConstant(): void
    {
        $statements = 0;

        foreach (SourceTree::files('src/Integration/Database') as $file => $code) {
            foreach ((new NodeFinder())->findInstanceOf($this->statements($code), Node\Stmt\ClassMethod::class) as $method) {
                foreach ((new NodeFinder())->findInstanceOf($method, Node\Expr\MethodCall::class) as $call) {
                    if (!$call->name instanceof Node\Identifier || !\in_array($call->name->toString(), self::TAKES_SQL, true)) {
                        continue;
                    }
                    $sql = $call->getArgs()[0]->value;
                    // The callers of a method that passes its statement on are checked here too.
                    $isPassedOn = \in_array($method->name->toString(), self::TAKES_SQL, true)
                        && $sql instanceof Node\Expr\Variable && $method->params[0]->var instanceof Node\Expr\Variable
                        && $sql->name === $method->params[0]->var->name;
                    self::assertTrue($sql instanceof Node\Expr\ClassConstFetch || $isPassedOn, "{$file}:{$call->getStartLine()}");
                    ++$statements;
                }
            }
        }

        self::assertGreaterThan(20, $statements, 'the statements were found');
    }

    #[Test]
    public function aCallWithThreeOrMoreArgumentsNamesThem(): void
    {
        $positional = [];

        foreach (SourceTree::files('src') as $file => $code) {
            foreach ((new NodeFinder())->findInstanceOf($this->statements($code), Node\Expr\CallLike::class) as $call) {
                // The style of a function is the function's own (§30).
                if ($call instanceof Node\Expr\FuncCall || $call->isFirstClassCallable() || $this->isVariadic($call)) {
                    continue;
                }
                $arguments = array_filter($call->getArgs(), static fn(Node\Arg $argument): bool => !$argument->unpack);
                if (\count($arguments) >= 3 && array_any($arguments, static fn(Node\Arg $argument): bool => null === $argument->name)) {
                    $positional[] = "{$file}:{$call->getStartLine()}";
                }
            }
        }

        self::assertSame([], $positional);
    }

    #[Test]
    public function aTestIsMarkedAndNamedByWhatItShows(): void
    {
        $tests = 0;

        foreach (SourceTree::files('tests') as $file => $code) {
            if (!str_ends_with($file, 'Test.php')) {
                continue;
            }
            $class = 'KaririCode\AI\Knowledge\Tests\\' . strtr(substr($file, 0, -4), '/', '\\');
            self::assertTrue(class_exists($class), $class);
            foreach (SourceTree::methods(new \ReflectionClass($class)) as $method) {
                if (!$method->isPublic() || $method->isStatic()) {
                    continue;
                }
                self::assertNotSame([], $method->getAttributes(Test::class), "{$file}: {$method->getName()}");
                self::assertStringStartsNotWith('test', $method->getName(), $file);
                ++$tests;
            }
        }

        self::assertGreaterThan(100, $tests, 'the tests were found');
    }

    private function isVariadic(Node\Expr\CallLike $call): bool
    {
        return $call instanceof Node\Expr\StaticCall && $call->name instanceof Node\Identifier
            && \in_array($call->name->toString(), self::VARIADIC, true);
    }

    /** @return list<Node\Stmt> */
    private function statements(string $code): array
    {
        return array_values((new ParserFactory())->createForHostVersion()->parse($code) ?? []);
    }
}
