<?php

declare(strict_types=1);

namespace Live627\PhpCsFixer\CustomFixers;

use PhpCsFixer\AbstractFixer;
use PhpCsFixer\FixerDefinition\CodeSample;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;

/**
 * Replaces array_key_exists() calls with equivalent isset() expressions.
 *
 * This fixer transforms:
 *
 * ```php
 * array_key_exists('foo', $array);
 * ```
 *
 * into:
 *
 * ```php
 * isset($array['foo']);
 * ```
 *
 * The fixer operates directly on the token stream and avoids generating
 * intermediate PHP code where possible. Argument boundaries and the closing
 * parenthesis are determined with a single scan of the function call, allowing
 * the replacement token sequence to be assembled without rescanning it.
 *
 * Nested expressions are supported for both the key and array arguments:
 *
 * ```php
 * array_key_exists(
 *     strtolower($key),
 *     getData($group, $index)
 * );
 * ```
 *
 * becomes:
 *
 * ```php
 * isset(getData($group, $index)[strtolower($key)]);
 * ```
 *
 * This fixer is risky because array_key_exists() and isset() are not
 * semantically equivalent. array_key_exists() returns true when a key
 * exists and its value is null, whereas isset() returns false in that
 * situation.
 *
 * Example:
 *
 * ```php
 * $data = ['foo' => null];
 *
 * array_key_exists('foo', $data); // true
 * isset($data['foo']);            // false
 * ```
 *
 * As a result, this fixer should only be used when the codebase guarantees
 * that the checked values cannot be null, or when the behavioral change is
 * intentional.
 */
final class ArrayKeyExistsToIssetFixer extends AbstractFixer
{
	/****************
	 * Public methods
	 ****************/

	public function getName(): string
	{
		return 'Live627/' . parent::getName();
	}

	public function getDefinition(): FixerDefinitionInterface
	{
		return new FixerDefinition(
			'Replaces array_key_exists() with isset().',
			[
				new CodeSample(
					"<?php\narray_key_exists('foo', \$array);\n",
				),
			],
			null,
			'Changes behavior when the array element exists and contains null.  Be sure to have unit tests that cover every possible permutation!.',
		);
	}

	public function getPriority(): int
	{
		return 0;
	}

	public function isRisky(): bool
	{
		return true;
	}

	public function isCandidate(Tokens $tokens): bool
	{
		return $tokens->isTokenKindFound(T_STRING);
	}

	/******************
	 * Internal methods
	 ******************/

	/**
	 * Rewrites array_key_exists($key, $array) calls to isset($array[$key]).
	 *
	 * The fixer performs purely token-based transformations and avoids
	 * generating PHP source strings for replacements. Replacements are
	 * collected first and then applied in reverse order to prevent token
	 * indexes from shifting during iteration.
	 */
	protected function applyFix(\SplFileInfo $file, Tokens $tokens): void
	{
		$replacements = [];

		for ($index = 0, $count = $tokens->count(); $index < $count; ++$index) {
			$token = $tokens[$index];

			// We only care about calls to array_key_exists().
			if (!$token->isGivenKind(T_STRING) || $token->getContent() !== 'array_key_exists') {
				continue;
			}

			// Locate the opening parenthesis of the function call.
			$open = $tokens->getNextMeaningfulToken($index);

			if ($open === null || !$tokens[$open]->equals('(')) {
				continue;
			}

			// Find the argument boundaries and matching closing parenthesis.
			$args = $this->findArguments($tokens, $open + 1);

			// Skip malformed calls.
			if ($args === null) {
				continue;
			}

			// Build: isset(<array-expression>[<key-expression>])
			$replacement_tokens = [
				new Token([T_ISSET, 'isset']),
				new Token('('),
			];

			// Copy the second argument (array expression).
			for ($i = $args['array_start']; $i <= $args['array_end']; ++$i) {
				$replacement_tokens[] = $tokens[$i];
			}

			$replacement_tokens[] = new Token('[');

			// Copy the first argument (key expression).
			for ($i = $args['key_start']; $i <= $args['key_end']; ++$i) {
				$replacement_tokens[] = $tokens[$i];
			}

			$replacement_tokens[] = new Token(']');
			$replacement_tokens[] = new Token(')');

			$replacements[] = [
				'start' => $index,
				'end' => $args['end'],
				'tokens' => $replacement_tokens,
			];

			$index = $args['end'];
		}

		// Apply replacements from the end of the file toward the beginning.
		// This prevents earlier replacements from invalidating token indexes
		// for later ones.
		foreach (array_reverse($replacements) as $replacement) {
			$tokens->overrideRange($replacement['start'], $replacement['end'], $replacement['tokens']);
		}
	}

	/**
	 * Finds the top-level comma separating the arguments of an
	 * array_key_exists() call and returns the boundaries of both arguments
	 * and its closing parenthesis.
	 *
	 * This allows us to correctly split:
	 *
	 *     array_key_exists($key, $array)
	 *
	 * while ignoring commas contained inside nested expressions such as:
	 *
	 *     array_key_exists(foo($a, $b), $array)
	 *
	 * This method also tracks the first and last non-whitespace tokens of
	 * each argument while scanning.  Doing so avoids multiple calls to
	 * Tokens::getNextMeaningfulToken() and Tokens::getPrevMeaningfulToken(),
	 * reducing the number of token stream traversals required to build the
	 * replacement expression.
	 *
	 * Example:
	 *
	 *     array_key_exists($key, $data)
	 *                      ^----^ keyStart/keyEnd
	 *                            ^-----^ arrayStart/arrayEnd
	 *
	 * @param Tokens $tokens Token collection.
	 * @param int $start First token inside the argument list.
	 *
	 * @return array{
	 *     key_start: int,
	 *     key_end: int,
	 *     array_start: int,
	 *     array_end: int,
	 *     end: int
	 * }|null Returns null if the call does not have exactly two non-empty
	 * arguments and a matching closing parenthesis.
	 */
	private function findArguments(Tokens $tokens, int $start): ?array
	{
		$depth = 0;
		$comma = null;
		$extra_comma = false;
		$end = null;

		$key_start = null;
		$key_end = null;
		$array_start = null;
		$array_end = null;

		for ($i = $start, $count = $tokens->count(); $i < $count; ++$i) {
			$token = $tokens[$i];
			$content = $token->getContent();

			if ($depth === 0 && $content === ')') {
				$end = $i;

				break;
			}

			if ($depth === 0 && $content === ',') {
				if ($comma === null) {
					$comma = $i;
				} elseif ($extra_comma) {
					return null;
				} else {
					$extra_comma = true;
				}

				continue;
			}

			if ($extra_comma && !$token->isWhitespace()) {
				return null;
			}

			// Track the argument bounds during the same scan that finds the
			// separator and closing parenthesis.
			if (!$token->isWhitespace()) {
				if ($comma === null) {
					$key_start ??= $i;
					$key_end = $i;
				} else {
					$array_start ??= $i;
					$array_end = $i;
				}
			}

			if ($content === '(' || $content === '[' || $content === '{') {
				++$depth;
			} elseif ($content === ')' || $content === ']' || $content === '}') {
				--$depth;
			}
		}

		if ($comma === null || $end === null || $key_start === null || $array_start === null) {
			return null;
		}

		return [
			'key_start' => $key_start,
			'key_end' => $key_end,
			'array_start' => $array_start,
			'array_end' => $array_end,
			'end' => $end,
		];
	}
}
