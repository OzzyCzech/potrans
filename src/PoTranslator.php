<?php

namespace potrans;

use Gettext\Generator\MoGenerator;
use Gettext\Generator\PoGenerator;
use Gettext\Loader\PoLoader;
use Gettext\Translation;
use Gettext\Translations;
use potrans\translator\CacheKeyProvider;
use potrans\translator\InvalidTranslationException;
use potrans\translator\RateLimitException;
use potrans\translator\Translator;
use Psr\Cache\InvalidArgumentException;
use Symfony\Component\Cache\Adapter\AdapterInterface;

class PoTranslator {

	private const MAX_ATTEMPTS = 5;

	private Translator $translator;
	private AdapterInterface $cache;
	private Translations $sentences;

	/** @var array<int, array{Translation, string}> */
	private array $skipped = [];

	public function __construct(Translator $translator, AdapterInterface $cache) {
		$this->translator = $translator;
		$this->cache = $cache;
	}

	/**
	 * Read PO file
	 *
	 * @param string $filename
	 * @return Translations
	 */
	public function loadFile(string $filename): Translations {
		return $this->sentences = (new PoLoader())->loadFile($filename);
	}

	/**
	 * Save MO file
	 *
	 * @param string $filename
	 * @return bool
	 */
	public function saveMoFile(string $filename): bool {
		return (new MoGenerator())->generateFile($this->sentences, $filename);
	}

	/**
	 * Save PO file
	 *
	 * @param string $filename
	 * @return bool
	 */
	public function savePoFile(string $filename): bool {
		return (new PoGenerator())->generateFile($this->sentences, $filename);
	}

	/**
	 * Translate all sentences, those without a valid translation are skipped
	 *
	 * @param string $from
	 * @param string $to
	 * @param bool $force
	 * @throws InvalidArgumentException
	 * @return \Generator
	 */
	public function translate(string $from, string $to, bool $force = false): \Generator {
		$this->skipped = [];

		/** @var Translation $sentence */
		foreach ($this->sentences as $sentence) {

			// obsolete entries (#~) are not used
			if ($sentence->isDisabled()) {
				continue;
			}

			// sentence translation is missing or we re-translate everything
			if (!$sentence->isTranslated() || $force) {
				$translation = $this->cache->getItem($this->getCacheKey($sentence, $from, $to));

				if ($force || !$translation->isHit()) {

					try {
						$translation->set($this->getTranslation($sentence, $from, $to));
					} catch (InvalidTranslationException $e) {
						$this->skipped[] = [$sentence, $e->getMessage()];
						continue;
					}

					// save cache
					$this->cache->save($translation);
				}

				$sentence->translate($translation->get());

				yield $sentence;
			}
		}
	}

	/**
	 * Sentences skipped by the last translation with the reason
	 *
	 * @return array<int, array{Translation, string}>
	 */
	public function getSkipped(): array {
		return $this->skipped;
	}

	private function getCacheKey(Translation $sentence, string $from, string $to): string {
		return md5(serialize([
			$sentence->getContext(),
			$sentence->getOriginal(),
			$from,
			$to,
			$this->translator::class,
			$this->translator instanceof CacheKeyProvider ? $this->translator->getCacheKey($sentence) : null,
		]));
	}

	/**
	 * Translate sentence and try it again when the rate limit is reached
	 *
	 * @throws RateLimitException when all attempts fail
	 */
	private function getTranslation(Translation $sentence, string $from, string $to): string {
		for ($attempt = 1; ; $attempt++) {
			try {
				return $this->translator
					->from($from)
					->to($to)
					->getTranslation($sentence);
			} catch (RateLimitException $e) {
				if ($attempt >= self::MAX_ATTEMPTS) {
					throw $e;
				}
				$this->sleep(2 ** ($attempt - 1)); // 1, 2, 4, 8 seconds
			}
		}
	}

	protected function sleep(int $seconds): void {
		sleep($seconds);
	}
}
