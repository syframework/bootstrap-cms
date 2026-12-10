<?php
namespace Sy\Test\Component\Cms;

use PHPUnit\Framework\TestCase;
use Sy\Bootstrap\Component\Cms\Content;

/**
 * The wording of the translation dialog.
 *
 * The dialog is the engine's, so its labels must be the engine's vocabulary
 * (`DEFAULT_LABELS` in `syplugins.js`) plus the project dictionary. Two
 * consumers that translate the same concept under two source strings force
 * every project to keep two entries, which is what `Cms\Content` used to do
 * (`Translation identifier`, `Translation value`, `Add new translation slot`).
 */
class ContentLabelsTest extends TestCase {

	private static $source;

	private function source(): string {
		if (!isset(self::$source)) {
			self::$source = file_get_contents((new \ReflectionClass(Content::class))->getFileName());
		}
		return self::$source;
	}

	public function testTheDialogUsesTheEngineVocabulary() {
		$source = $this->source();

		foreach (['Key', 'Value', 'Insert a translation', 'Translation in %s'] as $label) {
			$this->assertStringContainsString(
				"\$this->_('" . $label . "'",
				$source,
				"the CMS dialog no longer translates `$label`"
			);
		}
	}

	public function testTheLegacyCmsWordingIsGone() {
		$source = $this->source();

		// Dead source strings: a project that still translates them would keep
		// entries nothing reads.
		foreach (['Translation identifier', 'Translation value', 'Add new translation slot'] as $legacy) {
			$this->assertStringNotContainsString("_('" . $legacy . "')", $source);
		}
	}

	public function testThePackageDictionaryCarriesThem() {
		$dictionary = include __DIR__ . '/../../../lang/bootstrap-cms/fr.php';

		// A project that translates none of them still gets French instead of
		// the English default, like every other CMS string.
		$this->assertSame('Clé', $dictionary['Key']);
		$this->assertSame('Valeur', $dictionary['Value']);
		$this->assertSame('Insérer une traduction', $dictionary['Insert a translation']);
		$this->assertArrayNotHasKey('Translation identifier', $dictionary);
	}

}
