<?php
/*
 * Copyright (C) 2026 DoliFisc
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';
require_once __DIR__.'/forms/form.class.php';

/**
 * Writes the values on top of the blank official PDF. The official background is imported as it is:
 * it is never redrawn nor modified.
 */
class DoliFiscPdf
{
	const FONT = 'helvetica';
	const SIZE = 8.0;
	/** Smallest size of a text: below, it is wrapped or cut, never made unreadable */
	const MIN_TEXT_SIZE = 6.0;
	/** Smallest size of an amount, which is never cut */
	const MIN_SIZE = 4.0;
	const AREA_SIZE = 9.0;

	/** @var DoliFiscForm */
	private $form;
	/** @var TCPDI */
	private $pdf;

	/**
	 * @param DoliFiscForm $form Form definition
	 */
	public function __construct(DoliFiscForm $form)
	{
		$this->form = $form;
	}

	/**
	 * @return string Path of the blank official PDF
	 */
	public function templatePath()
	{
		return dirname(__DIR__).'/assets/cerfa/'.$this->form->vintage.'/'.$this->form->pdfFile;
	}

	/**
	 * @param string                  $destination Output file
	 * @param array<int|string,mixed> $values      Values of the fields
	 * @param array<string,string>    $identity    Identification of the company (see DoliFiscSettings::identity())
	 * @param array<string,string>    $period      start, end (Y-m-d), sign_date, period_code, period_label,
	 *                                             deadline (the last ones printed as is)
	 * @param string                  $watermark   Watermark text, '' for none
	 * @return void
	 * @throws RuntimeException If the template cannot be used
	 */
	public function generate($destination, array $values, array $identity, array $period, $watermark = '')
	{
		$template = $this->templatePath();
		if (!is_readable($template)) {
			throw new RuntimeException('Missing template '.$template);
		}

		// A4 in points; each page then takes the size of the template page
		$pdf = pdf_getInstance(array(595.28, 841.89), 'pt', 'P');
		if (!class_exists('TCPDI') || !($pdf instanceof TCPDI)) {
			throw new RuntimeException('TCPDI is disabled (MAIN_DISABLE_TCPDI)');
		}
		$this->pdf = $pdf;
		$pdf->setPrintHeader(false);
		$pdf->setPrintFooter(false);
		$pdf->SetAutoPageBreak(false, 0);
		$pdf->SetMargins(0, 0, 0);
		$pdf->setCellPaddings(0, 0, 0, 0);
		$pdf->setCellMargins(0, 0, 0, 0);
		$pdf->setCellHeightRatio(1.15);
		$pdf->SetCreator('DoliFisc');
		$pdf->SetTitle($this->form->number);

		$fields = $this->form->getFields();
		$header = $this->form->getHeaderPositions();
		$nil = $this->form->nilField();
		$isNil = $nil !== '' && !empty($values[$nil]);
		$printZero = $isNil ? array() : $this->form->printZero();

		$pages = $pdf->setSourceFile($template);
		for ($page = 1; $page <= $pages; $page++) {
			$tpl = $pdf->importPage($page);
			$size = $pdf->getTemplateSize($tpl);
			$pdf->AddPage($size['w'] > $size['h'] ? 'L' : 'P', array($size['w'], $size['h']));
			$pdf->useTemplate($tpl, 0, 0, $size['w'], $size['h']);
			$pdf->SetTextColor(0, 0, 0);

			$this->header($page, $header, $identity, $period);

			foreach ($fields as $key => $field) {
				// A field without position is an option of the module
				if ($field['pos'] === null || (int) $field['pos'][0] !== $page || !array_key_exists($key, $values)) {
					continue;
				}
				$value = $values[$key];
				if ($field['type'] === 'amount') {
					// Empty boxes stay blank, except the totals the form wants written
					if ((int) $value === 0 && !in_array((string) $key, $printZero, true)) {
						continue;
					}
					$this->number($field['pos'], self::formatAmount((int) $value));
				} elseif ($field['type'] === 'number') {
					if ((string) $value !== '') {
						$this->number($field['pos'], self::formatNumber((string) $value));
					}
				} elseif ($field['type'] === 'check') {
					if (!empty($value)) {
						$this->check((float) $field['pos'][1], (float) $field['pos'][2]);
					}
				} elseif ((string) $value !== '') {
					if (isset($field['centers'])) {
						$this->comb((string) $value, $field['centers'], (float) $field['pos'][3]);
					} else {
						$this->text($field['pos'], (string) $value);
					}
				}
			}

			if ($watermark !== '') {
				$this->watermark($watermark, (float) $size['w'], (float) $size['h']);
			}
		}

		$pdf->Output($destination, 'F');
	}

	/**
	 * @param int $amount Amount
	 * @return string Whole euros with a space between thousands
	 */
	public static function formatAmount($amount)
	{
		return number_format((int) $amount, 0, ',', ' ');
	}

	/**
	 * @param string $number Number written with a dot
	 * @return string Number with the French decimal comma
	 */
	public static function formatNumber($number)
	{
		return str_replace('.', ',', (string) $number);
	}

	/**
	 * @param int                                   $page     Page
	 * @param array<string,array<int|string,mixed>> $header   Positions
	 * @param array<string,string>                  $identity Identification
	 * @param array<string,string>                  $period   Period and date of signature
	 * @return void
	 */
	private function header($page, array $header, array $identity, array $period)
	{
		$texts = $identity;
		foreach (array('sign_date', 'period_code', 'period_label', 'deadline') as $key) {
			$texts[$key] = (string) ($period[$key] ?? '');
		}
		$calendar = substr($period['end'], 5) === '12-31';

		foreach ($header as $key => $position) {
			// "#n" suffix: the same data printed twice
			$name = (string) strtok((string) $key, '#');
			if ($name === 'period') {
				if ($position['page'] === $page) {
					$this->periodBoxes($position, $period);
				}
			} elseif ($name === 'strike_calendar' || $name === 'strike_offset') {
				// The form carries two names: the one which does not apply is struck out
				if ((int) $position[0] === $page && $calendar === ($name === 'strike_calendar')) {
					$this->pdf->Line((float) $position[1], (float) $position[2], (float) $position[3], (float) $position[2], array('width' => 1.0, 'color' => array(0, 0, 0), 'dash' => 0));
				}
			} elseif (isset($position['centers'])) {
				if ($position['page'] === $page) {
					$this->comb((string) ($texts[$name] ?? ''), $position['centers'], (float) $position['baseline']);
				}
			} elseif ((int) $position[0] === $page && (string) ($texts[$name] ?? '') !== '') {
				$this->text($position, (string) $texts[$name]);
			}
		}
	}

	/**
	 * Day, month and year of the start and of the end of the period.
	 *
	 * @param array<int|string,mixed> $position page, baseline, centers, year_digits, year_size
	 * @param array<string,string>    $period   Period
	 * @return void
	 */
	private function periodBoxes(array $position, array $period)
	{
		$digits = (int) ($position['year_digits'] ?? 4);
		$parts = array();
		foreach (array($period['start'], $period['end']) as $date) {
			// Two digits when "20" is already printed
			array_push($parts, substr($date, 8, 2), substr($date, 5, 2), substr($date, 4 - $digits, $digits));
		}
		foreach ($parts as $i => $part) {
			// The year may have less room than the day and the month
			$size = $i % 3 === 2 ? (float) ($position['year_size'] ?? self::SIZE) : self::SIZE;
			$this->centered($part, (float) $position['centers'][$i], (float) $position['baseline'], $size, 'B');
		}
	}

	/**
	 * One character per box. A text of the wrong length is not printed at all rather than shifted.
	 *
	 * @param string       $text     Text
	 * @param float[]      $centers  Centers of the boxes
	 * @param float        $baseline Baseline
	 * @return void
	 */
	private function comb($text, array $centers, $baseline)
	{
		$characters = $text === '' ? array() : str_split($text);
		if (count($characters) !== count($centers)) {
			return;
		}
		foreach ($characters as $i => $character) {
			$this->centered($character, (float) $centers[$i], $baseline, 9);
		}
	}

	/**
	 * Amount or quantity, right aligned: shrunk if needed, never cut.
	 *
	 * @param array<int|string,mixed> $position page, x left, x right, baseline
	 * @param string                  $text     Formatted number
	 * @return void
	 */
	private function number(array $position, $text)
	{
		$width = (float) $position[2] - (float) $position[1];
		$size = self::SIZE;
		$this->pdf->SetFont(self::FONT, '', $size);
		while ($size > self::MIN_SIZE && $this->pdf->GetStringWidth($text) > $width) {
			$size -= 0.25;
			$this->pdf->SetFont(self::FONT, '', $size);
		}
		$this->baselineCell((float) $position[1], (float) $position[3], $width, $text, 'R');
	}

	/**
	 * Text which never leaves its place. On one line it is shrunk down to the smallest readable size, then
	 * written on two lines if the position has 'rows' (offsets of their baselines), then cut with "…". In an
	 * area (the position gives a bottom, its fourth value is then the top) it is wrapped, then cut.
	 *
	 * @param array<int|string,mixed> $position page, x left, x right, baseline or top, [align], [bottom], ['style'], ['rows']
	 * @param string                  $text     Text
	 * @return void
	 */
	private function text(array $position, $text)
	{
		$x = (float) $position[1];
		$width = (float) $position[2] - $x;
		$align = isset($position[4]) ? (string) $position[4] : 'L';
		$style = (string) ($position['style'] ?? '');
		$measure = function ($string) {
			return (float) $this->pdf->GetStringWidth($string);
		};

		if (isset($position[5])) {
			$top = (float) $position[3];
			$height = (float) $position[5] - $top;
			for ($size = self::AREA_SIZE; ; $size -= 0.5) {
				$this->pdf->SetFont(self::FONT, $style, $size);
				$lines = (int) max(1, floor($height / ($size * 1.15)));
				$wrapped = self::wrap($text, $width, $lines, $measure);
				if (!$wrapped['cut'] || $size <= self::MIN_TEXT_SIZE) {
					break;
				}
			}
			foreach ($wrapped['lines'] as $i => $line) {
				$this->baselineCell($x, $top + $size * (0.9 + 1.15 * $i), $width, $line, $align);
			}
			return;
		}

		$baseline = (float) $position[3];
		$text = trim(str_replace(array("\r", "\n"), array('', ' '), $text));
		for ($size = self::SIZE; ; $size -= 0.25) {
			$this->pdf->SetFont(self::FONT, $style, $size);
			if ($measure($text) <= $width) {
				$this->baselineCell($x, $baseline, $width, $text, $align);
				return;
			}
			if ($size <= self::MIN_TEXT_SIZE) {
				break;
			}
		}
		$rows = $position['rows'] ?? array(0.0);
		$wrapped = self::wrap($text, $width, count($rows), $measure);
		foreach ($wrapped['lines'] as $i => $line) {
			$this->baselineCell($x, $baseline + (float) $rows[$i], $width, $line, $align);
		}
	}

	/**
	 * Word wrap into a maximum number of lines. A word wider than a line is broken. When the text does not
	 * fit, the last line ends with "…".
	 *
	 * @param string                 $text     Text, may contain line breaks
	 * @param float                  $width    Width of a line
	 * @param int                    $maxLines Maximum number of lines
	 * @param callable(string):float $measure  Width of a string
	 * @return array{lines:string[],cut:bool}
	 */
	public static function wrap($text, $width, $maxLines, $measure)
	{
		$lines = array();
		foreach (explode("\n", str_replace("\r", '', $text)) as $paragraph) {
			$line = '';
			foreach (preg_split('/ +/', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY) ?: array() as $word) {
				$candidate = $line === '' ? $word : $line.' '.$word;
				if ($measure($candidate) <= $width) {
					$line = $candidate;
					continue;
				}
				if ($line !== '') {
					$lines[] = $line;
				}
				$line = $word;
				while ($measure($line) > $width && mb_strlen($line, 'UTF-8') > 1) {
					$length = mb_strlen($line, 'UTF-8') - 1;
					while ($length > 1 && $measure(mb_substr($line, 0, $length, 'UTF-8')) > $width) {
						$length--;
					}
					$lines[] = mb_substr($line, 0, $length, 'UTF-8');
					$line = mb_substr($line, $length, null, 'UTF-8');
				}
			}
			$lines[] = $line;
		}
		if (count($lines) <= $maxLines) {
			return array('lines' => $lines, 'cut' => false);
		}
		$lines = array_slice($lines, 0, $maxLines);
		$last = $lines[$maxLines - 1];
		while ($last !== '' && $measure($last.'…') > $width) {
			$last = mb_substr($last, 0, mb_strlen($last, 'UTF-8') - 1, 'UTF-8');
		}
		$lines[$maxLines - 1] = rtrim($last).'…';
		return array('lines' => $lines, 'cut' => true);
	}

	/**
	 * @param float  $x        Left
	 * @param float  $baseline Baseline of the text
	 * @param float  $width    Width
	 * @param string $text     Text
	 * @param string $align    L, C or R
	 * @return void
	 */
	private function baselineCell($x, $baseline, $width, $text, $align)
	{
		$this->pdf->SetXY($x, $baseline);
		// calign "L": the cell is placed so that the baseline of the font is at the current Y
		$this->pdf->Cell($width, 0, $text, 0, 0, $align, false, '', 0, true, 'L', 'M');
	}

	/**
	 * @param string $text     Text
	 * @param float  $center   Horizontal center
	 * @param float  $baseline Baseline
	 * @param float  $size     Font size
	 * @param string $style    Font style
	 * @return void
	 */
	private function centered($text, $center, $baseline, $size, $style = '')
	{
		$this->pdf->SetFont(self::FONT, $style, $size);
		$width = $this->pdf->GetStringWidth($text) + 2;
		$this->baselineCell($center - $width / 2, $baseline, $width, $text, 'C');
	}

	/**
	 * Cross in a check box.
	 *
	 * @param float $x Center
	 * @param float $y Center
	 * @return void
	 */
	private function check($x, $y)
	{
		$half = 2.6;
		$style = array('width' => 1.0, 'cap' => 'round', 'color' => array(0, 0, 0), 'dash' => 0);
		$this->pdf->Line($x - $half, $y - $half, $x + $half, $y + $half, $style);
		$this->pdf->Line($x - $half, $y + $half, $x + $half, $y - $half, $style);
	}

	/**
	 * @param string $text   Text
	 * @param float  $width  Page width
	 * @param float  $height Page height
	 * @return void
	 */
	private function watermark($text, $width, $height)
	{
		$pdf = $this->pdf;
		$size = 110;
		$pdf->SetFont(self::FONT, 'B', $size);
		// A negative abscissa would be counted from the right edge: the unrotated text must fit in the page
		$textWidth = $pdf->GetStringWidth($text);
		if ($textWidth > $width - 40) {
			$size *= ($width - 40) / $textWidth;
			$pdf->SetFont(self::FONT, 'B', $size);
			$textWidth = $pdf->GetStringWidth($text);
		}
		$pdf->SetAlpha(0.13);
		$pdf->SetTextColor(190, 0, 0);
		$pdf->StartTransform();
		$pdf->Rotate(50, $width / 2, $height / 2);
		$this->baselineCell(($width - $textWidth) / 2, $height / 2 + $size * 0.35, $textWidth, $text, 'C');
		$pdf->StopTransform();
		$pdf->SetAlpha(1);
		$pdf->SetTextColor(0, 0, 0);
	}
}
