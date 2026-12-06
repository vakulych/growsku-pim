<?php
declare(strict_types=1);

namespace App;

/** Normalize supplier price strings from common European and English number formats. */
final class DecimalValue
{
    public static function normalize($value, float $max = 9999999999.9999): ?string
    {
        if (!is_scalar($value)) return null;
        $raw=trim((string)$value);
        if($raw==='') return null;
        $raw=preg_replace('/(?:uah|usd|eur|rub|kzt|byn|pln|грн\.?|руб\.?|тенге|тг|₴|₽|₸|[$€])/iu','',$raw)??$raw;
        $raw=preg_replace('/[\s\x{00A0}\x{202F}\x{2009}\x{2007}\'’`]/u','',$raw)??$raw;
        if($raw===''||$raw[0]==='-'||$raw[0]==='+') return null;
        if(!preg_match('/^\d[\d.,]*$/D',$raw)) return null;

        $comma=strrpos($raw,','); $dot=strrpos($raw,'.');
        $decimalPos=max($comma===false?-1:$comma,$dot===false?-1:$dot);
        if($decimalPos<0) { $integer=$raw; $fraction=''; }
        else {
            $hasBoth=$comma!==false&&$dot!==false;
            $lastSeparator=$raw[$decimalPos];
            $parts=explode($lastSeparator,$raw);
            $last=$parts[count($parts)-1];
            $priorRaw=implode($lastSeparator,array_slice($parts,0,-1));
            if($last===''||!ctype_digit($last)||!ctype_digit(str_replace([',','.'],'',$priorRaw))) return null;
            $prior=str_replace([',','.'],'',$priorRaw);
            $isGroupingOnly=!$hasBoth && strlen($last)===3 && (count($parts)>2 || (strlen($prior)<=3 && (int)$prior!==0));
            if($isGroupingOnly) {
                if(!preg_match('/^\d{1,3}(?:[,.]\d{3})+$/D',$raw)) return null;
                $integer=str_replace([',','.'],'',$raw); $fraction='';
            } else {
                if(strpbrk($priorRaw,',.')!==false&&!preg_match('/^\d{1,3}(?:[,.]\d{3})*$/D',$priorRaw)) return null;
                $integer=$prior; $fraction=$last;
            }
        }
        $integer=ltrim($integer,'0');
        if($integer==='') $integer='0';
        if(strlen($fraction)>6) return null;
        $normalized=$integer.($fraction!==''?'.'.$fraction:'');
        $number=(float)$normalized;
        if(!is_finite($number)||$number>$max) return null;
        return $normalized;
    }
}
