<?php

namespace potrans\translator;

use Gettext\Translation;
use Gettext\Translations;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * @see https://learn.microsoft.com/en-us/azure/ai-services/translator/text-translation/reference/v3/translate
 */
class AzureTranslator extends TranslatorAbstract implements CacheKeyProvider {

	use SourceTextTrait;

	private const URL = 'https://api.cognitive.microsofttranslator.com/translate';

	private const TAG = '<!--.*?-->|</?[a-z][^>]*>';
	private const ENTITY = '&(?:[a-z][a-z0-9]*|#\d+|#x[0-9a-f]+);';

	private const VOID_ELEMENTS = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];

	/** Languages with a different code in Azure, "pt" is Brazilian Portuguese there */
	private const LANGUAGE_CODES = [
		'mn' => 'mn-Cyrl',
		'no' => 'nb',
		'pt' => 'pt-PT',
		'pt-br' => 'pt',
		'sr' => 'sr-Cyrl',
		'tl' => 'fil',
		'zh' => 'zh-Hans',
	];

	private ClientInterface $client;
	private string $apiKey;
	private ?string $region;

	/**
	 * @param string|null $region region of the Azure resource, not needed for global resources
	 */
	public function __construct(ClientInterface $client, string $apiKey, ?string $region = null, ?Translations $pot = null, ?string $regex = null) {
		$this->client = $client;
		$this->apiKey = $apiKey;
		$this->region = $region;
		$this->setSource($pot, $regex);
	}

	/**
	 * @throws GuzzleException
	 * @throws RateLimitException
	 */
	public function getTranslation(Translation $sentence): string {
		$text = $this->getSourceText($sentence);
		if (trim($text) === '') {
			return $text;
		}

		$isHtml = preg_match('~' . self::TAG . '|' . self::ENTITY . '~is', $text) === 1;
		$ignored = $this->findIgnored($text);

		// Only HTML mode protects tags, entities and ignored parts
		if (!$isHtml && !$ignored) {
			return $this->restoreWhitespace($this->request($text, 'plain'), $text);
		}

		$parts = [];
		$html = $this->toHtml($text, $ignored, $parts);

		return $this->restoreWhitespace($this->fromHtml($this->request($html, 'html'), $text, $isHtml, $parts), $text);
	}

	/**
	 * The API trims the text and adds spaces before new lines
	 */
	private function restoreWhitespace(string $translation, string $original): string {
		if (!str_contains($original, " \n")) {
			$translation = preg_replace('/ +\n/', "\n", $translation) ?? $translation;
		}

		return $this->keepOuterWhitespace($translation, $original);
	}

	private function request(string $text, string $textType): string {
		$headers = ['Ocp-Apim-Subscription-Key' => $this->apiKey];
		if ($this->region) {
			$headers['Ocp-Apim-Subscription-Region'] = $this->region;
		}

		$response = $this->client->request('POST', self::URL, [
			'http_errors' => false,
			'headers' => $headers,
			'query' => [
				'api-version' => '3.0',
				'from' => $this->getLanguageCode($this->from),
				'to' => $this->getLanguageCode($this->to),
				'textType' => $textType,
			],
			'json' => [['Text' => $text]],
		]);

		$status = $response->getStatusCode();
		$data = json_decode((string) $response->getBody(), true);

		if ($status !== 200) {
			$message = sprintf('Azure Translator: %s (%s)', $data['error']['message'] ?? 'request failed', $data['error']['code'] ?? $status);
			throw $status === 429 ? new RateLimitException($message, $status) : new \RuntimeException($message, $status);
		}

		return $data[0]['translations'][0]['text'] ?? throw new \RuntimeException('Azure Translator: unexpected response');
	}

	private function getLanguageCode(string $language): string {
		return self::LANGUAGE_CODES[strtolower($language)] ?? $language;
	}

	/**
	 * Escape text outside of tags and wrap its ignored parts, tags are not translated by the API
	 *
	 * @param array<int, array{string, int}> $ignored
	 * @param string[] $parts ignored parts by their number in the data-potrans attribute
	 */
	private function toHtml(string $text, array $ignored, array &$parts): string {
		preg_match_all('~' . self::TAG . '~is', $text, $matches, PREG_OFFSET_CAPTURE);
		$tags = $matches[0];

		// Ignored elements are wrapped with their tags, otherwise the API can move other words into them
		$elements = array_filter($ignored, fn(array $match) => $this->isElement($match, $tags));
		foreach ($elements as [$element, $start]) {
			$tags = array_filter($tags, fn(array $tag) => $tag[1] < $start || $tag[1] >= $start + strlen($element));
		}

		$blocks = [];
		foreach ($tags as [$tag, $start]) {
			$blocks[$start] = [$tag, false];
		}
		foreach ($elements as [$element, $start]) {
			$blocks[$start] = [$element, true];
		}
		ksort($blocks);

		$html = '';
		$position = 0;
		foreach ($blocks as $start => [$block, $isIgnored]) {
			$html .= $this->textToHtml($text, $position, $start, $ignored, $parts);
			$html .= $isIgnored ? $this->wrap($block, $parts) : $block;
			$position = $start + strlen($block);
		}

		return $html . $this->textToHtml($text, $position, strlen($text), $ignored, $parts);
	}

	/**
	 * Check that the match contains complete elements, so the HTML is well-formed without it
	 *
	 * @param array{string, int} $match
	 * @param array<int, array{string, int}> $tags
	 */
	private function isElement(array $match, array $tags): bool {
		[$matchStart, $matchEnd] = [$match[1], $match[1] + strlen($match[0])];
		$opened = [];
		$found = false;

		foreach ($tags as [$tag, $start]) {
			$end = $start + strlen($tag);
			if ($end <= $matchStart || $start >= $matchEnd) {
				continue;
			}
			if ($start < $matchStart || $end > $matchEnd) {
				return false; // only a part of the tag
			}
			if (!preg_match('~^<(/?)([a-z][^\s/>]*)~i', $tag, $name) || str_ends_with($tag, '/>') || in_array(strtolower($name[2]), self::VOID_ELEMENTS, true)) {
				continue; // comments and elements without content
			}
			if ($name[1] === '') {
				$opened[] = strtolower($name[2]);
			} elseif (array_pop($opened) !== strtolower($name[2])) {
				return false;
			} else {
				$found = true;
			}
		}

		return $found && !$opened;
	}

	/**
	 * Escape text without tags between two offsets, a match can continue behind them
	 *
	 * @param array<int, array{string, int}> $ignored
	 * @param string[] $parts
	 */
	private function textToHtml(string $text, int $start, int $end, array $ignored, array &$parts): string {
		$html = '';
		foreach ($ignored as [$match, $offset]) {
			$from = max($offset, $start);
			$to = min($offset + strlen($match), $end);
			if ($from < $to) {
				$html .= $this->escape(substr($text, $start, $from - $start));
				$html .= $this->wrap(substr($text, $from, $to - $from), $parts);
				$start = $to;
			}
		}

		return $html . $this->escape(substr($text, $start, $end - $start));
	}

	/**
	 * @param string[] $parts
	 */
	private function wrap(string $part, array &$parts): string {
		$parts[] = $part;
		return sprintf('<span class="notranslate" data-potrans="%d">%s</span>', count($parts) - 1, $this->escape($part));
	}

	/**
	 * Put the original ignored parts back and decode entities which are not used in the original
	 *
	 * @param string[] $parts
	 */
	private function fromHtml(string $html, string $original, bool $isHtml, array $parts): string {
		$pieces = preg_split('~<span\b[^>]*\bdata-potrans="(\d+)"[^>]*>.*?</span>~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
		if ($pieces === false) {
			throw new \RuntimeException('Unable to read the translation: ' . preg_last_error_msg());
		}

		$text = '';
		foreach ($pieces as $index => $piece) {
			$text .= $index % 2 === 1 ? $parts[(int) $piece] ?? '' : $this->decode($piece, $original, $isHtml);
		}

		return $text;
	}

	private function decode(string $html, string $original, bool $isHtml): string {
		if (!$isHtml) {
			return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		}

		foreach (['&#39;' => "'", '&quot;' => '"', '&lt;' => '<', '&gt;' => '>', '&amp;' => '&'] as $entity => $character) {
			if (!str_contains($original, $entity)) {
				$html = str_replace($entity, $character, $html);
			}
		}

		return $html;
	}

	/**
	 * Escape special characters, existing entities are kept
	 */
	private function escape(string $text): string {
		return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false);
	}
}
