<?php

namespace OpenFormsLib\Mpdf\File;

class LocalContentLoader implements \OpenFormsLib\Mpdf\File\LocalContentLoaderInterface
{

	public function load($path)
	{
		return file_get_contents($path);
	}

}
