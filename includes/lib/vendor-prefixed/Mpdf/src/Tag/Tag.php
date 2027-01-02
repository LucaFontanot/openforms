<?php

namespace LiberondaFormsLib\Mpdf\Tag;

use LiberondaFormsLib\Mpdf\Strict;

use LiberondaFormsLib\Mpdf\Cache;
use LiberondaFormsLib\Mpdf\Color\ColorConverter;
use LiberondaFormsLib\Mpdf\CssManager;
use LiberondaFormsLib\Mpdf\Form;
use LiberondaFormsLib\Mpdf\Image\ImageProcessor;
use LiberondaFormsLib\Mpdf\Language\LanguageToFontInterface;
use LiberondaFormsLib\Mpdf\Mpdf;
use LiberondaFormsLib\Mpdf\Otl;
use LiberondaFormsLib\Mpdf\SizeConverter;
use LiberondaFormsLib\Mpdf\TableOfContents;

abstract class Tag
{

	use Strict;

	/**
	 * @var \LiberondaFormsLib\Mpdf\Mpdf
	 */
	protected $mpdf;

	/**
	 * @var \LiberondaFormsLib\Mpdf\Cache
	 */
	protected $cache;

	/**
	 * @var \LiberondaFormsLib\Mpdf\CssManager
	 */
	protected $cssManager;

	/**
	 * @var \LiberondaFormsLib\Mpdf\Form
	 */
	protected $form;

	/**
	 * @var \LiberondaFormsLib\Mpdf\Otl
	 */
	protected $otl;

	/**
	 * @var \LiberondaFormsLib\Mpdf\TableOfContents
	 */
	protected $tableOfContents;

	/**
	 * @var \LiberondaFormsLib\Mpdf\SizeConverter
	 */
	protected $sizeConverter;

	/**
	 * @var \LiberondaFormsLib\Mpdf\Color\ColorConverter
	 */
	protected $colorConverter;

	/**
	 * @var \LiberondaFormsLib\Mpdf\Image\ImageProcessor
	 */
	protected $imageProcessor;

	/**
	 * @var \LiberondaFormsLib\Mpdf\Language\LanguageToFontInterface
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
		return strtoupper(str_replace('LiberondaFormsLib\Mpdf\Tag\\', '', $tag));
	}

	protected function getAlign($property)
	{
		$property = strtolower($property);
		return array_key_exists($property, self::ALIGN) ? self::ALIGN[$property] : '';
	}

	abstract public function open($attr, &$ahtml, &$ihtml);

	abstract public function close(&$ahtml, &$ihtml);

}
