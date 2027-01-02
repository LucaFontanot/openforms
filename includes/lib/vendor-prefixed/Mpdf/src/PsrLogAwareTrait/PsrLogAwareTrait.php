<?php

namespace LiberondaFormsLib\Mpdf\PsrLogAwareTrait;

use LiberondaFormsLib\Psr\Log\LoggerInterface;

trait PsrLogAwareTrait 
{

	/**
	 * @var \LiberondaFormsLib\Psr\Log\LoggerInterface
	 */
	protected $logger;

	public function setLogger(LoggerInterface $logger)
	{
		$this->logger = $logger;
	}
	
}
