<?php

namespace potrans;

use Gettext\Languages\Language;

/**
 * Plural forms of a language defined by the Plural-Forms header
 */
class PluralForms {

	private const HEADER = '/^\s*nplurals\s*=\s*(\d+)\s*;\s*plural\s*=\s*([^;]+?)\s*;?\s*$/';
	private const TOKENS = '/\s*(\d+|n|\|\||&&|[=!<>]=|[-+*\/%<>!?:()])/A';

	/** Binary operators from the lowest precedence */
	private const OPERATORS = [['||'], ['&&'], ['==', '!='], ['<', '>', '<=', '>='], ['+', '-'], ['*', '/', '%']];

	/** @var array<int, int[]> */
	private array $examples;

	/** @var string[] */
	private array $tokens = [];
	private int $position = 0;
	private int $number = 0;

	/**
	 * @throws \InvalidArgumentException when the rule is not valid
	 */
	private function __construct(private readonly int $count, private readonly string $rule) {
		if ($count < 1) {
			throw new \InvalidArgumentException('Number of plural forms must be positive');
		}

		$offset = 0;
		while ($offset < strlen($rule)) {
			if (!preg_match(self::TOKENS, $rule, $match, 0, $offset)) {
				throw new \InvalidArgumentException(sprintf('Invalid plural rule "%s"', $rule));
			}
			$this->tokens[] = $match[1];
			$offset += strlen($match[0]);
		}

		$this->examples = array_fill(0, $count, []);
		foreach ([...range(0, 200), 1000, 1000000] as $number) {
			$this->examples[$this->evaluate($number)][] = $number;
		}
	}

	/**
	 * @return self|null null when the header is missing or not valid, e.g. in a template
	 */
	public static function fromHeader(?string $header): ?self {
		if ($header === null || !preg_match(self::HEADER, $header, $match)) {
			return null;
		}

		try {
			return new self((int) $match[1], $match[2]);
		} catch (\InvalidArgumentException) {
			return null;
		}
	}

	public static function fromLanguage(string $language): ?self {
		$language = Language::getById($language);
		return $language ? new self(count($language->categories), $language->formula) : null;
	}

	public function getCount(): int {
		return $this->count;
	}

	public function getHeader(): string {
		return sprintf('nplurals=%d; plural=%s;', $this->count, $this->rule);
	}

	/**
	 * Return numbers which use the form, by index of the form
	 *
	 * @return array<int, int[]>
	 */
	public function getExamples(): array {
		return $this->examples;
	}

	private function evaluate(int $number): int {
		$this->position = 0;
		$this->number = $number;
		$form = $this->parseTernary();

		if ($this->position !== count($this->tokens) || $form < 0 || $form >= $this->count) {
			throw new \InvalidArgumentException(sprintf('Invalid plural rule "%s"', $this->rule));
		}

		return $form;
	}

	private function parseTernary(): int {
		$condition = $this->parseBinary(0);
		if (!$this->accept('?')) {
			return $condition;
		}

		$then = $this->parseTernary();
		$this->expect(':');
		$else = $this->parseTernary();

		return $condition ? $then : $else;
	}

	private function parseBinary(int $level): int {
		if (!isset(self::OPERATORS[$level])) {
			return $this->parseUnary();
		}

		$left = $this->parseBinary($level + 1);
		while (in_array($operator = $this->tokens[$this->position] ?? null, self::OPERATORS[$level], true)) {
			$this->position++;
			$right = $this->parseBinary($level + 1);
			if ($right === 0 && ($operator === '/' || $operator === '%')) {
				throw new \InvalidArgumentException(sprintf('Division by zero in plural rule "%s"', $this->rule));
			}
			$left = (int) match ($operator) {
				'||' => $left || $right,
				'&&' => $left && $right,
				'==' => $left === $right,
				'!=' => $left !== $right,
				'<' => $left < $right,
				'>' => $left > $right,
				'<=' => $left <= $right,
				'>=' => $left >= $right,
				'+' => $left + $right,
				'-' => $left - $right,
				'*' => $left * $right,
				'/' => intdiv($left, $right),
				'%' => $left % $right,
			};
		}

		return $left;
	}

	private function parseUnary(): int {
		if ($this->accept('!')) {
			return (int) !$this->parseUnary();
		}
		if ($this->accept('(')) {
			$value = $this->parseTernary();
			$this->expect(')');
			return $value;
		}

		$token = $this->tokens[$this->position++] ?? '';
		if ($token !== 'n' && !ctype_digit($token)) {
			throw new \InvalidArgumentException(sprintf('Invalid plural rule "%s"', $this->rule));
		}

		return $token === 'n' ? $this->number : (int) $token;
	}

	private function accept(string $token): bool {
		if (($this->tokens[$this->position] ?? null) !== $token) {
			return false;
		}
		$this->position++;
		return true;
	}

	private function expect(string $token): void {
		if (!$this->accept($token)) {
			throw new \InvalidArgumentException(sprintf('Invalid plural rule "%s"', $this->rule));
		}
	}
}
