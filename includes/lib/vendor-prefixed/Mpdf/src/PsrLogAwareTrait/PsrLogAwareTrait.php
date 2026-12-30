<?php

namespace OpenFormsLib\Mpdf\PsrLogAwareTrait;

use OpenFormsLib\Psr\Log\LoggerInterface;

trait PsrLogAwareTrait 
{

	/**
	 * @var \OpenFormsLib\Psr\Log\LoggerInterface
	 */
	protected $logger;

	public function setLogger(LoggerInterface $logger)
	{
		$this->logger = $logger;
	}
	
}
