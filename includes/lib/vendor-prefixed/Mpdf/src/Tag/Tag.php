<?php

namespace OpenFormsLib\Mpdf\Tag;

use OpenFormsLib\Mpdf\Strict;

use OpenFormsLib\Mpdf\Cache;
use OpenFormsLib\Mpdf\Color\ColorConverter;
use OpenFormsLib\Mpdf\CssManager;
use OpenFormsLib\Mpdf\Form;
use OpenFormsLib\Mpdf\Image\ImageProcessor;
use OpenFormsLib\Mpdf\Language\LanguageToFontInterface;
use OpenFormsLib\Mpdf\Mpdf;
use OpenFormsLib\Mpdf\Otl;
use OpenFormsLib\Mpdf\SizeConverter;
use OpenFormsLib\Mpdf\TableOfContents;

abstract class Tag
{

	use Strict;

	/**
	 * @var \OpenFormsLib\Mpdf\Mpdf
	 */
	protected $mpdf;

	/**
	 * @var \OpenFormsLib\Mpdf\Cache
	 */
	protected $cache;

	/**
	 * @var \OpenFormsLib\Mpdf\CssManager
	 */
	protected $cssManager;

	/**
	 * @var \OpenFormsLib\Mpdf\Form
	 */
	protected $form;

	/**
	 * @var \OpenFormsLib\Mpdf\Otl
	 */
	protected $otl;

	/**
	 * @var \OpenFormsLib\Mpdf\TableOfContents
	 */
	protected $tableOfContents;

	/**
	 * @var \OpenFormsLib\Mpdf\SizeConverter
	 */
	protected $sizeConverter;

	/**
	 * @var \OpenFormsLib\Mpdf\Color\ColorConverter
	 */
	protected $colorConverter;

	/**
	 * @var \OpenFormsLib\Mpdf\Image\ImageProcessor
	 */
	protected $imageProcessor;

	/**
	 * @var \OpenFormsLib\Mpdf\Language\LanguageToFontInterface
	 */
	protected $languageToFont;

	const ALIGN = [
		'left' => 'L',
		'center' => 'C',
		'right' => 'R',
		'top' => 'T',
		'text-top' => 'TT',
		'middle' => 'M',
		'baseline' => 'BS',
		'bottom' => 'B',
		'text-bottom' => 'TB',
		'justify' => 'J'
	];

	public function __construct(
		Mpdf $mpdf,
		Cache $cache,
		CssManager $cssManager,
		Form $form,
		Otl $otl,
		TableOfContents $tableOfContents,
		SizeConverter $sizeConverter,
		ColorConverter $colorConverter,
		ImageProcessor $imageProcessor,
		LanguageToFontInterface $languageToFont
	) {

		$this->mpdf = $mpdf;
		$this->cache = $cache;
		$this->cssManager = $cssManager;
		$this->form = $form;
		$this->otl = $otl;
		$this->tableOfContents = $tableOfContents;
		$this->sizeConverter = $sizeConverter;
		$this->colorConverter = $colorConverter;
		$this->imageProcessor = $imageProcessor;
		$this->languageToFont = $languageToFont;
	}

	public function getTagName()
	{
		$tag = get_class($this);
		return strtoupper(str_replace('OpenFormsLib\Mpdf\Tag\\', '', $tag));
	}

	protected function getAlign($property)
	{
		$property = strtolower($property);
		return array_key_exists($property, self::ALIGN) ? self::ALIGN[$property] : '';
	}

	abstract public function open($attr, &$ahtml, &$ihtml);

	abstract public function close(&$ahtml, &$ihtml);

}
