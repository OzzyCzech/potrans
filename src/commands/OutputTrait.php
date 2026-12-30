<?php

namespace potrans\commands;

use potrans\PoTranslator;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Exception\RuntimeException;

/**
 * Output files handling shared by all commands
 */
trait OutputTrait {

	/**
	 * Return absolute path of existing and writable directory with trailing separator
	 */
	private function resolveOutputDir(string $outputDir): string {
		$path = realpath($outputDir);
		if ($path === false || !is_dir($path)) {
			throw new InvalidOptionException(sprintf('Output directory "%s" not found', $outputDir));
		}

		if (!is_writable($path)) {
			throw new InvalidOptionException(sprintf('Output directory "%s" is not writable', $path));
		}

		return rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
	}

	private function saveMoFile(PoTranslator $potrans, string $filename): void {
		if (!@$potrans->saveMoFile($filename)) {
			throw new RuntimeException(sprintf('Unable to write MO file "%s"', $filename));
		}
	}

	private function savePoFile(PoTranslator $potrans, string $filename): void {
		if (!@$potrans->savePoFile($filename)) {
			throw new RuntimeException(sprintf('Unable to write PO file "%s"', $filename));
		}
	}
}
