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

			$argument_starts = array_keys($args['arguments']);
			$key_start = $argument_starts[0];
			$array_start = $argument_starts[1];

			// Build: isset(<array-expression>[<key-expression>])
			$replacement_tokens = [
				new Token([T_ISSET, 'isset']),
				new Token('('),
			];

			// Copy the second argument (array expression).
			for ($i = $array_start; $i <= $args['arguments'][$array_start]; ++$i) {
				$replacement_tokens[] = $tokens[$i];
			}

			$replacement_tokens[] = new Token('[');

			// Copy the first argument (key expression).
			for ($i = $key_start; $i <= $args['arguments'][$key_start]; ++$i) {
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
	 * Finds the arguments and closing parenthesis of an array_key_exists()
	 * call.
	 *
	 * This allows us to correctly split:
	 *
	 *     array_key_exists($key, $array)
	 *
	 * while ignoring commas contained inside nested expressions such as:
	 *
	 *     array_key_exists(foo($a, $b), $array)
	 *
	 * Argument boundaries use the same start-index-to-end-index format as
	 * ArgumentsAnalyzer::getArguments(), with surrounding whitespace omitted.
	 *
	 * @param Tokens $tokens Token collection.
	 * @param int $start First token inside the argument list.
	 *
	 * @return array{
	 *     arguments: array<int, int>,
	 *     end: int
	 * }|null Returns null if the call does not have exactly two arguments
	 * and a matching closing parenthesis.
	 */
	private function findArguments(Tokens $tokens, int $start): ?array
	{
		$depth = 0;
		$arguments = [];
		$argument_start = null;
		$end = null;
		$argument_end = null;
		$unmatched_question_marks = 0;

		for ($i = $start, $count = $tokens->count(); $i < $count; ++$i) {
			$token = $tokens[$i];
			$content = $token->getContent();

			if ($depth === 0 && $content === ')') {
				if ($unmatched_question_marks > 0) {
					return null;
				}

				if ($argument_start !== null) {
					$arguments[$argument_start] = $argument_end;
				}

				$end = $i;

				break;
			}

			if ($depth === 0 && $content === ',') {
				if ($unmatched_question_marks > 0 || $argument_start === null || \count($arguments) >= 2) {
					return null;
				}

				$arguments[$argument_start] = $argument_end;
				$argument_start = null;
				$argument_end = null;

				continue;
			}

			if ($depth === 0 && $content === '?') {
				++$unmatched_question_marks;
			} elseif ($depth === 0 && $content === ':' && $unmatched_question_marks > 0) {
				--$unmatched_question_marks;
			} elseif ($depth === 0 && $token->isGivenKind(T_ELLIPSIS)) {
				return null;
			}

			if (!$token->isWhitespace()) {
				$argument_start ??= $i;
				$argument_end = $i;
			}

			if ($content === '(' || $content === '[' || $content === '{') {
				++$depth;
			} elseif ($content === ')' || $content === ']' || $content === '}') {
				--$depth;
			}
		}

		if ($end === null || \count($arguments) !== 2) {
			return null;
		}

		return [
			'arguments' => $arguments,
			'end' => $end,
		];
	}
}
