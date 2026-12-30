<?php

namespace potrans;

use Gettext\Generator\MoGenerator;
use Gettext\Generator\PoGenerator;
use Gettext\Headers;
use Gettext\Loader\PoLoader;
use Gettext\Translation;
use Gettext\Translations;
use potrans\translator\CacheKeyProvider;
use potrans\translator\InvalidTranslationException;
use potrans\translator\PluralTranslator;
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
		// gettext needs the Plural-Forms header to choose the right form
		return (new MoGenerator())->includeHeaders()->generateFile($this->sentences, $filename);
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

			$forms = $sentence->getPlural() && $this->translator instanceof PluralTranslator ? $this->getPluralForms($to) : null;

			// sentence translation is missing or we re-translate everything
			if (!$this->isTranslated($sentence, $forms) || $force) {
				$translation = $this->cache->getItem($this->getCacheKey($sentence, $from, $to, $forms));

				if ($force || !$translation->isHit()) {

					try {
						$translation->set($this->getTranslation($sentence, $from, $to, $forms));
					} catch (InvalidTranslationException $e) {
						$this->skipped[] = [$sentence, $e->getMessage()];
						continue;
					}

					// save cache
					$this->cache->save($translation);
				}

				if ($forms) {
					$this->translatePlural($sentence, $translation->get(), $force);
				} else {
					$sentence->translate($translation->get());
				}

				yield $sentence;
			}
		}
	}

	/**
	 * Return plural forms from the header of the file, or those of the language when the header is not valid
	 */
	private function getPluralForms(string $language): ?PluralForms {
		$headers = $this->sentences->getHeaders();
		$forms = PluralForms::fromHeader($headers->get(Headers::HEADER_PLURAL));

		if ($forms === null && ($forms = PluralForms::fromLanguage($language))) {
			$headers->set(Headers::HEADER_PLURAL, $forms->getHeader());
		}

		return $forms;
	}

	private function isTranslated(Translation $sentence, ?PluralForms $forms): bool {
		return $sentence->isTranslated()
			&& ($forms === null || !in_array('', $sentence->getPluralTranslations($forms->getCount() - 1), true));
	}

	/**
	 * @param string[] $translations translations of all forms
	 */
	private function translatePlural(Translation $sentence, array $translations, bool $force): void {
		if (!$force) {
			// keep forms which are already translated
			$current = [(string) $sentence->getTranslation(), ...$sentence->getPluralTranslations()];
			foreach ($translations as $form => $translation) {
				$translations[$form] = ($current[$form] ?? '') !== '' ? $current[$form] : $translation;
			}
		}

		$sentence->translate(array_shift($translations));
		$sentence->translatePlural(...$translations);
	}

	/**
	 * Sentences skipped by the last translation with the reason
	 *
	 * @return array<int, array{Translation, string}>
	 */
	public function getSkipped(): array {
		return $this->skipped;
	}

	private function getCacheKey(Translation $sentence, string $from, string $to, ?PluralForms $forms): string {
		return md5(serialize([
			$sentence->getContext(),
			$sentence->getOriginal(),
			$from,
			$to,
			$this->translator::class,
			$this->translator instanceof CacheKeyProvider ? $this->translator->getCacheKey($sentence) : null,
			...($forms ? [$sentence->getPlural(), $forms->getHeader()] : []),
		]));
	}

	/**
	 * Translate sentence and try it again when the rate limit is reached
	 *
	 * @return string|string[] translation, or translations of all plural forms
	 * @throws RateLimitException when all attempts fail
	 */
	private function getTranslation(Translation $sentence, string $from, string $to, ?PluralForms $forms): string|array {
		for ($attempt = 1; ; $attempt++) {
			try {
				$translator = $this->translator->from($from)->to($to);

				if ($forms === null) {
					return $translator->getTranslation($sentence);
				}
				if (!$translator instanceof PluralTranslator) {
					throw new \LogicException(sprintf('Methods from() and to() of %s must return a translator with plural forms', $this->translator::class));
				}

				return $translator->getPluralTranslations($sentence, $forms);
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
