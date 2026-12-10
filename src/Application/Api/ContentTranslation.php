<?php
namespace Sy\Bootstrap\Application\Api;

class ContentTranslation extends \Sy\Bootstrap\Component\Api {

	public function __construct() {
		parent::__construct();
		$this->addTranslator(__DIR__ . '/../../../lang/bootstrap-cms');
	}

	public function security() {
		$service = \Project\Service\Container::getInstance();
		if (!$service->user->getCurrentUser()->hasPermission('content-update')) {
			throw new \Sy\Bootstrap\Component\Api\ForbiddenException('Permission denied');
		}
	}

	/**
	 * Retrieve content translation
	 */
	public function getAction() {
		$key = $this->get('key');
		if (is_null($key)) {
			return $this->requestError([
				'status'  => 'ko',
				'message' => 'Missing key parameter',
			]);
		}

		$service = \Project\Service\Container::getInstance();
		$lang = $service->lang->getLang();
		$translation = $service->contentTranslation->retrieve(['lang' => $lang, 'key' => $key]);

		if (empty($translation)) {
			return $this->ok([
				'status' => 'ok',
				'value'  => $key,
			]);
		}

		return $this->ok([
			'status' => 'ok',
			'value'  => $translation['value'],
		]);
	}

	/**
	 * Update content translation
	 *
	 * An empty `value` is the delete action of the dialog, never an emptied
	 * field: `(lang, key)` is the primary key, so a translation is either
	 * stored or absent, and an empty string would only hide the project
	 * dictionary the marker falls back to at render time. Before the
	 * translations editor (1.31.0) the same request stored that empty string.
	 *
	 * The write carries the CSRF token of the session, like `Api\Content`: the
	 * translation routes are posted from the editor document, and an endpoint
	 * that deletes rows must not rest on the cookie alone. A stale token is
	 * answered with a fresh one, which the dialog adopts and retries.
	 */
	public function postAction() {
		$service = \Project\Service\Container::getInstance();
		try {
			// Update page
			$key   = $this->post('key');
			$value = $this->post('value');
			$lang  = $this->post('lang');
			$csrf  = $this->post('csrf');

			if ($csrf !== $service->user->getCsrfToken()) {
				return $this->requestError([
					'status'  => 'ko',
					'message' => $this->_('You have taken too long to submit the form please try again'),
					'csrf'    => $service->user->getCsrfToken(),
				]);
			}

			if (!is_string($key) or trim($key) === '' or !is_string($value)) {
				return $this->requestError([
					'status'  => 'ko',
					'message' => 'Missing key or value parameter',
				]);
			}

			// `t_content_translation.lang` is a NOT NULL varchar(3): a client that
			// sends nothing (or garbage) must not reach the write with NULL.
			if (!is_string($lang) or preg_match('/^[a-z]{2,3}$/', $lang) !== 1) {
				$lang = $service->lang->getLang();
			}

			$key = trim($key);
			if ($value === '') {
				// Removal is an explicit button in the dialog; a language the
				// author did not open is never posted, so this clears exactly
				// the slot that was asked for.
				$service->contentTranslation->remove($lang, $key);
			} else {
				$service->contentTranslation->save($lang, $key, $value);
			}
			return $this->ok(['status' => 'ok']);
		} catch (\Sy\Db\MySql\Exception $e) {
			$this->logError($e);
			return $this->serverError([
				'status' => 'ko',
				'message' => $this->_('Database error'),
			]);
		}
	}

}
