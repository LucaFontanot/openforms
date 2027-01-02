<?php

namespace LiberondaFormsLib\Mpdf\File;

class LocalContentLoader implements \LiberondaFormsLib\Mpdf\File\LocalContentLoaderInterface
{

	public function load($path)
	{
		return file_get_contents($path);
	}

}
