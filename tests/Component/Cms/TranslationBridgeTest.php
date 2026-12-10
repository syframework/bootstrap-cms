<?php
namespace Sy\Test\Component\Cms;

use PHPUnit\Framework\TestCase;
use Sy\Bootstrap\Component\Cms\EditorConfig;
use Sy\Bootstrap\Wysiwyg\Lib\Config;

/**
 * The CMS options through the engine reader.
 *
 * `EditorConfig` hands option names to `bootstrap-wysiwyg`, and `Config::resolve()`
 * silently drops any name it does not know: a typo, or an option added by a
 * newer engine than the one installed, reaches the browser as "no feature" with
 * no error anywhere. Resolving the real CMS array with the real reader is the
 * only place that seam is checked.
 */
class TranslationBridgeTest extends TestCase {

	private function resolve(array $overrides = []): array {
		$options = EditorConfig::build(
			7,
			'fr',
			'token',
			[
				'save'         => '/api/content',
				'csrf'         => '/api/csrf',
				'image_browse' => '/editor/content/browse?type=image',
				'image_upload' => '/editor/content/upload?type=image',
				'file_browse'  => '/editor/content/browse?type=file',
				'file_upload'  => '/editor/content/upload?type=file',
				'translate'    => '/api/content-translation',
			],
			[
				'engine'   => '/assets/js/wysiwyg.js',
				'editorJs' => '/hugerte.min.js',
				'plugins'  => '/assets/js/plugins',
			],
			[],
			$overrides['translations'] ?? ['hello' => 'bonjour'],
			$overrides['labels'] ?? ['language' => 'Traduction', 'key' => 'Cl&eacute;', 'value' => 'Valeur', 'add' => 'Ajouter'],
			null,
			$overrides['translationsByLang'] ?? [],
			$overrides['languages'] ?? [],
			$overrides['theme'] ?? null
		);

		return Config::resolve($options)->toArray();
	}

	public function testTheEngineReadsTheSiteDictionary() {
		$config = $this->resolve([
			'translationsByLang' => [
				'fr' => ['hello' => 'bonjour'],
				'en' => ['hello' => 'hello'],
			],
			'languages' => [
				['code' => 'fr', 'name' => 'Fran&ccedil;ais'],
				['code' => 'en', 'name' => 'English'],
			],
		]);

		$this->assertSame([
			'fr' => ['hello' => 'bonjour'],
			'en' => ['hello' => 'hello'],
		], $config['translationsByLang']);
		$this->assertSame([
			['code' => 'fr', 'name' => 'Français'],
			['code' => 'en', 'name' => 'English'],
		], $config['translateLanguages']);
	}

	public function testTheEngineReadsTheDeleteOptIn() {
		// Without it the dialog would not offer Delete, and an emptied field
		// would be posted — which the endpoint now reads as a removal.
		$this->assertTrue($this->resolve()['translateDelete']);
	}

	public function testTheEngineReadsTheEndpointAndLabels() {
		$config = $this->resolve();

		$this->assertSame('/api/content-translation', $config['translateUrl']);
		$this->assertSame('fr', $config['translateLang']);
		$this->assertSame(['hello' => 'bonjour'], $config['translations']);
		$this->assertSame('Clé', $config['translateLabels']['key']);
	}

	public function testTheEngineReadsTheTheme() {
		// The engine maps it onto `skin` at init; a value it does not know
		// would be dropped in silence.
		$this->assertSame('light', $this->resolve()['theme']);
		$this->assertSame('dark', $this->resolve(['theme' => 'dark'])['theme']);
		$this->assertSame('auto', $this->resolve(['theme' => 'auto'])['theme']);
	}

	public function testNoLanguageMeansNoGrid() {
		$config = $this->resolve();

		// The engine treats both as optional: the dialog keeps its single
		// `value` field instead of drawing an empty grid.
		$this->assertSame([], $config['translationsByLang']);
		$this->assertSame([], $config['translateLanguages']);
	}

}
