<?php
declare(strict_types=1);

enum AF_ACS_CompetenceRank: int
{
    case Unlearned = 0;
    case Novice = 25;
    case Specialist = 50;
    case Expert = 75;
    case Master = 100;
}
