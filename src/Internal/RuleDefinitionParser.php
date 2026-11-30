<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;
use InvalidArgumentException;
use JsonException;

/**
 * @internal Parses call syntax without resolving or constructing any rules.
 * A rule name is an identifier; literal strings must use JSON double quotes.
 */
final class RuleDefinitionParser
{
    public const int MAX_DEPTH = 64;

    private int $offset = 0;

    private function __construct(private readonly string $source) {}

    /** @return non-empty-list<RuleCall> */
    public static function parse(string $definition): array
    {
        $parser = new self($definition);
        $rules = $parser->sequence(0);
        if ($parser->peek() !== null) {
            throw $parser->syntaxError('Unexpected token.');
        }
        return $rules;
    }

    /** @return non-empty-list<RuleCall> */
    private function sequence(int $depth): array
    {
        if ($depth > self::MAX_DEPTH) {
            throw $this->syntaxError('Rule nesting limit exceeded.');
        }

        $rules = [$this->rule($depth)];
        while ($this->consume('|')) {
            $rules[] = $this->rule($depth);
        }
        return $rules;
    }

    private function rule(int $depth): RuleCall
    {
        $name = $this->identifier();
        $arguments = [];

        if ($this->consume('(')) {
            if ($this->consume(')')) {
                return new RuleCall($name, []);
            }
            do {
                $arguments[] = $this->argument($depth + 1);
            } while ($this->consume(','));

            if (!$this->consume(')')) {
                throw $this->syntaxError('Expected a closing parenthesis.');
            }
        }

        return new RuleCall($name, $arguments);
    }

    /** @return scalar|null|non-empty-list<RuleCall> */
    private function argument(int $depth): string|int|float|bool|array|null
    {
        $char = $this->peek();

        if ($char === '"') {
            return $this->quotedString();
        }

        if ($char !== null && str_contains('0123456789+-.', $char)) {
            if (preg_match('/\G[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?/', $this->source, $match, 0, $this->offset) !== 1) {
                throw $this->syntaxError('Invalid number literal.');
            }
            $this->offset += strlen($match[0]);
            try {
                $number = NumberParser::tryParse($match[0]);
                if ($number !== null && NumericComparator::compareDecimal($number, $match[0]) === 0) {
                    return $number;
                }
            } catch (InvalidArgumentException) {
                // Invalid numeric conversion is a declaration syntax error.
            }
            throw $this->syntaxError('Number cannot be represented exactly; quote exact decimal bounds.');
        }

        $start = $this->offset;
        $name = $this->identifier();
        if ($this->peek() !== '(' && $this->peek() !== '|') {
            if ($name === 'true' || $name === 'false' || $name === 'null') {
                return match ($name) {
                    'true' => true,
                    'false' => false,
                    'null' => null,
                };
            }
        }

        $this->offset = $start;
        return $this->sequence($depth);
    }

    private function quotedString(): string
    {
        $start = $this->offset++;
        $escaped = false;
        $length = strlen($this->source);
        while ($this->offset < $length) {
            $char = $this->source[$this->offset++];
            if (!$escaped && $char === '"') {
                try {
                    $decoded = json_decode(substr($this->source, $start, $this->offset - $start), flags: JSON_THROW_ON_ERROR);
                    if (!is_string($decoded)) {
                        throw $this->syntaxError('Invalid string literal.');
                    }
                    return $decoded;
                } catch (JsonException) {
                    throw $this->syntaxError('Invalid string literal.');
                }
            }
            $escaped = !$escaped && $char === '\\';
        }
        throw $this->syntaxError('Unterminated string literal.');
    }

    private function identifier(): string
    {
        $this->peek();
        if (preg_match('/\G[A-Za-z_][A-Za-z0-9_-]*/', $this->source, $match, 0, $this->offset) !== 1) {
            throw $this->syntaxError('Expected a rule name or literal.');
        }
        $this->offset += strlen($match[0]);
        return $match[0];
    }

    /** @phpstan-impure Advances the cursor past whitespace. */
    private function peek(): ?string
    {
        $this->offset += strspn($this->source, " \t\r\n\v\f", $this->offset);
        return $this->source[$this->offset] ?? null;
    }

    /** @phpstan-impure Advances the cursor on a match. */
    private function consume(string $token): bool
    {
        if ($this->peek() !== $token) {
            return false;
        }
        ++$this->offset;
        return true;
    }

    private function syntaxError(string $message): InvalidArgumentException
    {
        return new InvalidArgumentException($message . ' At byte ' . $this->offset . '.');
    }
}
