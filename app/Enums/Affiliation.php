<?php

namespace App\Enums;

/**
 * A person's place on the scale of one voter group: a strong supporter
 * (firm) or a lighter one (leaning), or neutral. The group names and colors
 * are never fixed in code: they come from the "groups" setting.
 *
 * The first two groups keep their original values (0 to 4), so records made
 * before more groups were possible still read the same. Further groups
 * continue from 5, a firm and then a leaning value each, up to Affiliation::MAX_GROUPS.
 */
enum Affiliation: int
{
    case GroupOneFirm = 0;
    case GroupOneLeaning = 1;
    case Neutral = 2;
    case GroupTwoLeaning = 3;
    case GroupTwoFirm = 4;
    case GroupThreeFirm = 5;
    case GroupThreeLeaning = 6;
    case GroupFourFirm = 7;
    case GroupFourLeaning = 8;
    case GroupFiveFirm = 9;
    case GroupFiveLeaning = 10;
    case GroupSixFirm = 11;
    case GroupSixLeaning = 12;
    case GroupSevenFirm = 13;
    case GroupSevenLeaning = 14;
    case GroupEightFirm = 15;
    case GroupEightLeaning = 16;
    case GroupNineFirm = 17;
    case GroupNineLeaning = 18;
    case GroupTenFirm = 19;
    case GroupTenLeaning = 20;
    case GroupElevenFirm = 21;
    case GroupElevenLeaning = 22;
    case GroupTwelveFirm = 23;
    case GroupTwelveLeaning = 24;

    /** How many voter groups the system can hold. */
    public const MAX_GROUPS = 12;

    /**
     * The group's slot (0 for the first group, 1 for the second, and so on),
     * or null when neutral.
     */
    public function slot(): ?int
    {
        return match (true) {
            $this === self::Neutral => null,
            $this === self::GroupOneFirm, $this === self::GroupOneLeaning => 0,
            $this === self::GroupTwoFirm, $this === self::GroupTwoLeaning => 1,
            default => intdiv($this->value - 5, 2) + 2,
        };
    }

    public function isLeaning(): bool
    {
        return match (true) {
            $this === self::GroupOneLeaning, $this === self::GroupTwoLeaning => true,
            $this->value >= 5 => ($this->value - 5) % 2 === 1,
            default => false,
        };
    }

    /**
     * The value of a firm or leaning supporter of the group in a slot.
     */
    public static function forSlot(int $slot, bool $leaning): self
    {
        return match (true) {
            $slot === 0 => $leaning ? self::GroupOneLeaning : self::GroupOneFirm,
            $slot === 1 => $leaning ? self::GroupTwoLeaning : self::GroupTwoFirm,
            default => self::from(5 + ($slot - 2) * 2 + ($leaning ? 1 : 0)),
        };
    }
}
