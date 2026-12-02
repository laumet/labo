<?php
class PDF extends FPDF
{
    function Header()
    {
        // title of the generator line
        global $selector;

        $this->Cell(0, 14, txtconv($selector['title']), 1, 1, 'C');
        $this->SetY(30);
    }
}
