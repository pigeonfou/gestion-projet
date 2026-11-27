<?php
require __DIR__.'/../includes/r1b_steps.php';
$validated=[1,2,3];$before=$validated;
foreach ([
    [1,4,$validated,false,true],
    [4,4,$validated,false,true],
    [5,4,$validated,false,false],
    [4,4,[1,3],false,false],
    [9,2,[1],true,true],
    [10,2,[1],true,false],
] as [$step,$progress,$state,$debug,$expected]) {
    if (r1bCanOpenStep($step,$progress,$state,$debug)!==$expected) throw new RuntimeException('Navigation conditionnelle incorrecte');
}
if ($validated!==$before) throw new RuntimeException('Le debug modifie les validations');
echo "Navigation conditionnelle et debug sans changement de validation OK\n";
