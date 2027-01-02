<?php

/*
| Cities whose attractions can be imported with "php artisan attractions:import".
*/
return [

    'toronto' => [
        'name' => 'Toronto',
        'latitude' => 43.6532,
        'longitude' => -79.3832,
        'radius_km' => 30,
        // Well-known places that the kinds below miss, such as neighbourhoods.
        'also' => [
            'Q7589489', // St. Lawrence Market
            'Q934422', // Distillery District
            'Q3195260', // Kensington Market
            'Q2963746', // Chinatown
            'Q1537553', // Gooderham Building
            'Q511316', // Union Station
            'Q543254', // Scarborough Bluffs
            'Q26810464', // Rouge National Urban Park
            'Q7826486', // Toronto Railway Museum
            'Q5293642', // Don Valley Brick Works
            'Q24883816', // Toronto Sign
        ],
    ],

    // Wikidata kinds of place worth visiting. Their subtypes count too.
    'kinds' => [
        'Q33506' => 'Museum',
        'Q1007870' => 'Art gallery',
        'Q2281788' => 'Aquarium',
        'Q43501' => 'Zoo',
        'Q194195' => 'Amusement park',
        'Q1046088' => 'Hall of fame',
        'Q23413' => 'Castle',
        'Q1440300' => 'Observation tower',
        'Q330284' => 'Market',
        'Q40080' => 'Beach',
        'Q22698' => 'Park',
        'Q1107656' => 'Garden',
        'Q1402592' => 'Islands',
        'Q174782' => 'Square',
        'Q24354' => 'Theatre',
        'Q1060829' => 'Concert hall',
        'Q483110' => 'Stadium',
        'Q641226' => 'Arena',
        'Q25550691' => 'City hall',
    ],

    // Places with Wikipedia articles in fewer languages are left out.
    'minimum_languages' => 3,

];
