<?php
namespace Sy\Bootstrap\Service;

/**
 * Translation dictionary of the CMS (`t_content_translation`).
 *
 * The table is global to the site, unlike `t_place_translation` which is scoped
 * by place: a key written in one content is reused by every content, which is
 * what an author expects from a site dictionary. `lang` and `key` are the
 * primary key, so an empty value is not a translation of the empty string: it
 * is the absence of a translation, and the row goes (see `remove()`).
 */
class ContentTranslation extends \Sy\Bootstrap\Service\Crud {

	public function __construct() {
		parent::__construct('contentTranslation');
	}

	/**
	 * Every translation of the site, grouped by language.
	 *
	 * The translations editor draws one row per key and one column per
	 * language, so it reads the whole dictionary once instead of one query per
	 * language.
	 *
	 * @return array lang => [key => value]
	 */
	public function dictionaryAll() {
		$dictionary = [];
		foreach ($this->retrieveAll() as $row) {
			if (!isset($dictionary[$row['lang']])) $dictionary[$row['lang']] = [];
			$dictionary[$row['lang']][$row['key']] = $row['value'];
		}
		return $dictionary;
	}

	/**
	 * Store one translation.
	 *
	 * Upsert on the `(lang, key)` primary key: the editor never has to know
	 * whether the slot already exists.
	 *
	 * @param  string $lang
	 * @param  string $key
	 * @param  string $value
	 * @return int
	 */
	public function save($lang, $key, $value) {
		return $this->change([
			'lang'  => $lang,
			'key'   => $key,
			'value' => $value,
		], ['value' => $value]);
	}

	/**
	 * Remove one translation: one language of one key.
	 *
	 * An emptied field in the dialogue means "this key has no translation in
	 * that language", so the row goes and the marker falls back to the project
	 * dictionary at render time instead of printing an empty string.
	 *
	 * @param  string $lang
	 * @param  string $key
	 * @return int
	 */
	public function remove($lang, $key) {
		return $this->delete(['lang' => $lang, 'key' => $key]);
	}

}
