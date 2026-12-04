<?php
// Built-in build templates (game knowledge, safe to commit).
// db.php seeds each job into the templates table once; later edits in the database are kept.
// updatedAt is not stored here: index.php fills it from the templates table.
return array(
    'kensei' => array(
        'job' => 'kensei',
        'name' => 'Kensei (farming)',
        'statWeights' => array('str' => 3, 'agi' => 2, 'dex' => 2, 'luk' => 2, 'crit' => 2, 'atk' => 1),
        'avoidStats' => array(),
        'targetStats' => array('str' => 119, 'agi' => 113, 'vit' => 58, 'int' => 1, 'dex' => 66, 'luk' => 75),
        'skills' => array(
            array('name' => 'Oboro Ranbu', 'level' => 10),
            array('name' => 'Issen', 'level' => 10),
            array('name' => 'Meikyo Shisui', 'level' => 10),
            array('name' => 'Katana Mastery', 'level' => 10),
            array('name' => 'Zanshin', 'level' => 10),
            array('name' => 'Kasumi Edge', 'level' => 10),
            array('name' => 'Akatsuki Kenki', 'level' => 10),
        ),
        'carriedPassives' => array('Close-Combat Mastery', 'Fatal Sense', 'Twin Strike', 'Phantom Predator'),
        'weaponTypes' => array('Katana'),
        // Blood Lord 6-piece set: these armor slots count toward the set
        'setRequirement' => array(
            'set' => 'Blood Lord',
            'pieces' => 6,
            'slots' => array('armor', 'head', 'face', 'mouth', 'garment', 'shoes'),
        ),
        'source' => 'seed',
    ),
    'ironfist' => array(
        'job' => 'ironfist',
        'name' => 'Iron Fist (bosses)',
        'statWeights' => array('str' => 3, 'vit' => 3, 'luk' => 2, 'atk' => 1),
        'avoidStats' => array('agi'),
        'skills' => array(
            array('name' => 'Hanuman Leap', 'level' => 10),
            array('name' => 'Crocodile Tail Sweep', 'level' => 10),
            array('name' => 'Narai', 'level' => 10),
            array('name' => 'Three-Step', 'level' => 10),
            array('name' => 'Hemp-Bound', 'level' => 10),
            array('name' => 'Phlai Chumphon', 'level' => 10),
            array('name' => 'Leklai Iron Body', 'level' => 10),
        ),
        'carriedPassives' => array('Close-Combat Mastery', 'Weight Training', 'Vigor', 'Meditation'),
        'weaponTypes' => array('Cestus'),
        // The brief does not give Iron Fist its own set rule; it reuses the Blood Lord rule (flagged in the report)
        'setRequirement' => array(
            'set' => 'Blood Lord',
            'pieces' => 6,
            'slots' => array('armor', 'head', 'face', 'mouth', 'garment', 'shoes'),
        ),
        'source' => 'seed',
    ),
);
