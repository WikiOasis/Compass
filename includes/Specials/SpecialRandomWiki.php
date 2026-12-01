<?php

namespace WikiOasis\Compass\Specials;

use MediaWiki\HTMLForm\HTMLForm;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Status\Status;
use Miraheze\CreateWiki\Services\CreateWikiDatabaseUtils;
use Miraheze\CreateWiki\Services\CreateWikiValidator;
use stdClass;

class SpecialRandomWiki extends SpecialPage {

	public function __construct(
		private readonly CreateWikiDatabaseUtils $databaseUtils,
		private readonly CreateWikiValidator $validator
	) {
		parent::__construct( 'RandomWiki' );
	}

	/**
	 * @param ?string $par @phan-unused-param
	 */
	public function execute( $par ): void {
		$this->setHeaders();
		$this->outputHeader();

		$formDescriptor = [
			'intro' => [
				'type' => 'info',
				'default' => $this->msg( 'randomwiki-header' )->text(),
			],
			'language' => [
				'type' => 'language',
				'name' => 'language',
				'label-message' => 'compass-table-language',
				'default' => 'en',
			],
			'category' => [
				'type' => 'select',
				'name' => 'category',
				'label-message' => 'compass-table-category',
				'required' => true,
				'options' => $this->getConfig()->get( 'CreateWikiCategories' ),
			],
		];

		if ( $this->getConfig()->get( 'CreateWikiUseInactiveWikis' ) ) {
			$formDescriptor['state'] = [
				'type' => 'select',
				'name' => 'inactive',
				'label-message' => 'compass-table-state',
				'options-messages' => [
					'compass-label-any' => '*',
					'compass-label-active' => 'active',
					'compass-label-inactive' => 'inactive',
				],
				'default' => '*',
			];
		}

		$htmlForm = HTMLForm::factory( 'ooui', $formDescriptor, $this->getContext() );
		$htmlForm
			->setSubmitCallback( [ $this, 'redirectWiki' ] )
			->setMethod( 'post' )
			->setWrapperLegendMsg( 'randomwiki-parameters' )
			->setSubmitTextMsg( 'search' )
			->prepareForm()
			->show();
	}

	public function redirectWiki( array $formData ): bool|Status {
		$randomWiki = $this->getRandomWiki(
			$formData['state'] ?? '',
			$formData['category'],
			$formData['language']
		);

		if ( !$randomWiki || !isset( $randomWiki->wiki_dbname ) ) {
			// No wiki matches the selected criteria
			return Status::newFatal( 'randomwiki-nowikifound' );
		}

		$url = $randomWiki->wiki_url ?:
			$this->validator->getValidUrl( $randomWiki->wiki_dbname );
		$this->getOutput()->redirect( $url );
		return true;
	}

	private function getRandomWiki(
		string $state,
		string $category,
		string $language
	): stdClass|false {
		$conditions = [];

		if ( $category ) {
			$conditions['wiki_category'] = $category;
		}

		if ( $language ) {
			$conditions['wiki_language'] = $language;
		}

		if ( $this->getConfig()->get( 'CreateWikiUseInactiveWikis' ) ) {
			if ( $state === 'inactive' ) {
				$conditions['wiki_inactive'] = 1;
			} elseif ( $state === 'active' ) {
				$conditions['wiki_inactive'] = 0;
			}
		}

		// Never randomly offer closed or private wikis
		if ( $this->getConfig()->get( 'CreateWikiUseClosedWikis' ) ) {
			$conditions['wiki_closed'] = 0;
		}

		if ( $this->getConfig()->get( 'CreateWikiUsePrivateWikis' ) ) {
			$conditions['wiki_private'] = 0;
		}

		$conditions['wiki_deleted'] = 0;

		return $this->randFromConds( $conditions );
	}

	private function randFromConds( array $conds ): stdClass|false {
		$dbr = $this->databaseUtils->getGlobalReplicaDB();

		// MySQL is ever the outlier
		$random_function = $dbr->getType() === 'mysql' ? 'RAND()' : 'random()';

		return $dbr->newSelectQueryBuilder()
			->table( 'cw_wikis' )
			->fields( [ 'wiki_dbname', 'wiki_url' ] )
			->conds( $conds )
			->limit( 1 )
			->caller( __METHOD__ )
			->orderBy( $random_function )
			->fetchRow();
	}

	/** @inheritDoc */
	protected function getGroupName(): string {
		return 'wiki';
	}
}
