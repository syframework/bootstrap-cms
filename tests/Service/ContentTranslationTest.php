<?php
namespace Sy\Test\Service;

use PHPUnit\Framework\TestCase;
use Sy\Bootstrap\Service\ContentTranslation;

/**
 * The site dictionary service of the CMS.
 *
 * `Sy\Bootstrap\Service\Crud` reads lazily (`Crud::__construct()` only stores
 * the id), so the grouping is exercised on a stub that answers the row set and
 * records the writes: no database is needed.
 */
class ContentTranslationTest extends TestCase {

	/**
	 * @param array     $rows  Rows answered by retrieveAll()
	 * @param \stdClass $calls Receives the write calls and the read count
	 * @return ContentTranslation
	 */
	private function stub(array $rows, \stdClass $calls) {
		return new class($rows, $calls) extends ContentTranslation {

			private $rows;
			private $calls;

			public function __construct(array $rows, \stdClass $calls) {
				parent::__construct();
				$this->rows  = $rows;
				$this->calls = $calls;
			}

			public function retrieveAll(array $parameters = []) {
				$this->calls->read = (isset($this->calls->read) ? $this->calls->read : 0) + 1;
				$this->calls->parameters = $parameters;
				return $this->rows;
			}

			public function change(array $fields, array $updates = []) {
				$this->calls->change = [$fields, $updates];
				return 1;
			}

			public function delete(array $pk) {
				$this->calls->delete = $pk;
				return 1;
			}

		};
	}

	public function testDictionaryAllGroupsByLanguage() {
		$calls = new \stdClass();
		$service = $this->stub([
			['lang' => 'fr', 'key' => 'hello', 'value' => 'bonjour'],
			['lang' => 'en', 'key' => 'hello', 'value' => 'hello'],
			['lang' => 'fr', 'key' => 'bye', 'value' => 'au revoir'],
			['lang' => 'es', 'key' => 'hello', 'value' => ''],
		], $calls);

		$dictionary = $service->dictionaryAll();

		$this->assertSame(['fr', 'en', 'es'], array_keys($dictionary));
		$this->assertSame(['hello' => 'bonjour', 'bye' => 'au revoir'], $dictionary['fr']);
		$this->assertSame(['hello' => 'hello'], $dictionary['en']);
		// An empty value is a stored row, not an absent one: the grid shows it
		// as a filled cell, and the engine treats the emptiness as no text.
		$this->assertSame(['hello' => ''], $dictionary['es']);
	}

	public function testDictionaryAllReadsTheTableOnce() {
		$calls = new \stdClass();
		$service = $this->stub([
			['lang' => 'fr', 'key' => 'hello', 'value' => 'bonjour'],
			['lang' => 'en', 'key' => 'hello', 'value' => 'hello'],
		], $calls);

		$service->dictionaryAll();

		// One row set for every column of the grid, not one query per language.
		$this->assertSame(1, $calls->read);
		$this->assertSame([], $calls->parameters);
	}

	public function testDictionaryAllOnAnEmptyTable() {
		$calls = new \stdClass();
		$service = $this->stub([], $calls);

		$this->assertSame([], $service->dictionaryAll());
	}

	public function testSaveUpsertsTheValue() {
		$calls = new \stdClass();
		$service = $this->stub([], $calls);

		$service->save('fr', 'hello', 'bonjour');

		$this->assertSame([
			['lang' => 'fr', 'key' => 'hello', 'value' => 'bonjour'],
			['value' => 'bonjour'],
		], $calls->change);
	}

	public function testRemoveDeletesOneLanguageOfOneKey() {
		$calls = new \stdClass();
		$service = $this->stub([], $calls);

		$service->remove('es', 'hello');

		// The primary key is `(lang, key)`: the row of that language goes, the
		// other languages of the same key stay.
		$this->assertSame(['lang' => 'es', 'key' => 'hello'], $calls->delete);
	}

}
