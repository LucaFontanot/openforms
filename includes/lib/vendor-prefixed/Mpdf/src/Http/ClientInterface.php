<?php

namespace OpenFormsLib\Mpdf\Http;

use OpenFormsLib\Psr\Http\Message\RequestInterface;

interface ClientInterface
{

	public function sendRequest(RequestInterface $request);

}
