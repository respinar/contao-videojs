<?php

declare(strict_types=1);

use Respinar\ContaoVideojsBundle\Controller\ContentElement\VideojsController;

$GLOBALS['TL_DCA']['tl_content']['palettes'][VideojsController::TYPE] = '
    {type_legend},type,headline,title;
    {source_legend},playerSRC;
    {texttrack_legend},textTrackSRC;
    {player_legend},playerOptions,playerSize,playerPreload,playerCaption,playerStart,playerStop;
    {poster_legend:hide},posterSRC;
    {template_legend:hide},customTpl;
    {protected_legend:hide},protected;
    {expert_legend:hide},cssID;
    {invisible_legend:hide},invisible,start,stop';
