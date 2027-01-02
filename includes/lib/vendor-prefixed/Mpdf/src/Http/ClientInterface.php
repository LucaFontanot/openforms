<?php

namespace LiberondaFormsLib\Mpdf\Http;

use LiberondaFormsLib\Psr\Http\Message\RequestInterface;

interface ClientInterface
{

	public function sendRequest(RequestInterface $request);

}
