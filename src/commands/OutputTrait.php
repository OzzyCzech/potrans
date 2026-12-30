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
	 * Return absolute path of existing directory with trailing separator and check that output files can be written
	 *
	 * @param string[] $files names of output files
	 */
	private function resolveOutputDir(string $outputDir, array $files): string {
		$path = realpath($outputDir);
		if ($path === false || !is_dir($path)) {
			throw new InvalidOptionException(sprintf('Output directory "%s" not found', $outputDir));
		}

		$path = rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
		foreach ($files as $file) {
			// existing file can be writable even in a read-only directory
			if (!is_writable(file_exists($path . $file) ? $path . $file : $path)) {
				throw new InvalidOptionException(sprintf('Output file "%s" is not writable', $path . $file));
			}
		}

		return $path;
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
