<?php
// Sort clothing sizes by fit, footwear sizes numerically, other labels naturally.
function compareProductSizes(string $left, string $right): int
{
    $order = ['XXS'=>0,'2XS'=>0,'XS'=>1,'S'=>2,'M'=>3,'L'=>4,'XL'=>5,'XXL'=>6,'2XL'=>6,'XXXL'=>7,'3XL'=>7,'4XL'=>8,'5XL'=>9,'6XL'=>10];
    $a = strtoupper(trim($left));
    $b = strtoupper(trim($right));
    if (isset($order[$a]) && isset($order[$b])) return $order[$a] <=> $order[$b];
    if (isset($order[$a])) return -1;
    if (isset($order[$b])) return 1;
    if (is_numeric($a) && is_numeric($b)) return (float)$a <=> (float)$b;
    return strnatcasecmp($a, $b);
}

function sortProductSizes(array $sizes): array
{
    $sizes = array_values($sizes);
    usort($sizes, 'compareProductSizes');
    return $sizes;
}

