<?php
/** Interne Stammdatenquelle: aktive Betriebsnummern, Stand 14.10.2026. */
declare(strict_types=1);
return json_decode(<<<'JSON'
[
  {
    "name": "Celanese",
    "areas": [
      {
        "number": "1-001-0004",
        "name": "Trioxan"
      },
      {
        "number": "1-001-0013",
        "name": "Chemikanten ChemOps"
      },
      {
        "number": "1-001-0017",
        "name": "Mischer"
      },
      {
        "number": "1-001-0018",
        "name": "Pulverabsackung/Flake filling"
      },
      {
        "number": "1-001-0058",
        "name": "Probentransport und Fahrdienstleistung"
      },
      {
        "number": "1-001-0085",
        "name": "Betriebsmanagement"
      },
      {
        "number": "1-001-0091",
        "name": "Schichtunterstützung"
      }
    ],
    "id": "001",
    "new_site_code": "betrieb_001",
    "new_acl_code": "CELANESE",
    "site_codes": [
      "celanese_iph",
      "celanese"
    ],
    "names": [
      "Celanese",
      "Celanese IPH"
    ],
    "acl_codes": [
      "CELANESE"
    ]
  },
  {
    "name": "TOPAS Oberhausen",
    "areas": [
      {
        "number": "1-016-0005",
        "name": "Abfüllung"
      },
      {
        "number": "1-016-0005",
        "name": "Norbornen"
      }
    ],
    "id": "016",
    "new_site_code": "betrieb_016",
    "new_acl_code": "TOPAS",
    "site_codes": [
      "topas_oberhausen",
      "topas"
    ],
    "names": [
      "TOPAS Oberhausen",
      "Topas"
    ],
    "acl_codes": [
      "TOPAS",
      "TOPASOBERHAUSEN"
    ]
  },
  {
    "name": "Landesbetrieb Hessisches Landeslabor (LHL)",
    "areas": [
      {
        "number": "1-045-0061",
        "name": "Probentransport (LHL)"
      }
    ],
    "id": "045",
    "new_site_code": "betrieb_045",
    "new_acl_code": "LHL",
    "site_codes": [
      "lhl_kassel",
      "lhl"
    ],
    "names": [
      "Landesbetrieb Hessisches Landeslabor (LHL)",
      "LHL Kassel",
      "LHL"
    ],
    "acl_codes": [
      "LHL",
      "LHLKASSEL"
    ]
  },
  {
    "name": "Bayer CropScience GmbH - Frankfurt",
    "areas": [
      {
        "number": "1-046-0062",
        "name": "Flüssigkeiten AC1-F in C547/C570"
      },
      {
        "number": "1-046-0063",
        "name": "Feststoffe ACV in G480/G482"
      },
      {
        "number": "1-046-0065",
        "name": "Leitung Bayer"
      },
      {
        "number": "1-046-0067",
        "name": "Fricke (Flüssig Großbeinde)"
      },
      {
        "number": "1-046-0068",
        "name": "Umfüllung"
      },
      {
        "number": "1-046-0069",
        "name": "CoPack"
      },
      {
        "number": "1-046-0071",
        "name": "G813"
      },
      {
        "number": "1-046-0072",
        "name": "Kraftfahrer Bayer"
      },
      {
        "number": "1-046-0073",
        "name": "Staplerfahrer Bayer"
      }
    ],
    "id": "046",
    "new_site_code": "betrieb_046",
    "new_acl_code": "FRA",
    "site_codes": [
      "bayer_frankfurt",
      "bayer_cropscience_frankfurt",
      "frankfurt"
    ],
    "names": [
      "Bayer CropScience GmbH - Frankfurt",
      "Frankfurt",
      "Bayer Frankfurt",
      "Bayer CropScience Frankfurt"
    ],
    "acl_codes": [
      "FRA",
      "BAYERFRANKFURT"
    ]
  },
  {
    "name": "Bayer AG Bergkamen",
    "areas": [
      {
        "number": "1-059-0086",
        "name": "Werkinterne Transport- und Logistikdienstleistung im Werk Bergkamen"
      },
      {
        "number": "1-059-0086",
        "name": "Magazin"
      }
    ],
    "id": "059",
    "new_site_code": "betrieb_059",
    "new_acl_code": "BAYERBERGKAMEN",
    "site_codes": [
      "bayer_bergkamen"
    ],
    "names": [
      "Bayer AG Bergkamen",
      "Bayer Bergkamen"
    ],
    "acl_codes": [
      "BAYERBERGKAMEN"
    ]
  },
  {
    "name": "LANXESS Organometallics GmbH",
    "areas": [
      {
        "number": "1-060-0087",
        "name": "Fahrten mit einem Tugmaster im Werk Bergkamen"
      }
    ],
    "id": "060",
    "new_site_code": "betrieb_060",
    "new_acl_code": "LANXESS",
    "site_codes": [
      "lanxess_organometallics",
      "lanxess"
    ],
    "names": [
      "LANXESS Organometallics GmbH",
      "LANXESS"
    ],
    "acl_codes": [
      "LANXESS"
    ]
  },
  {
    "name": "Chemfidence Services GmbH",
    "areas": [
      {
        "number": "1-067-0092",
        "name": "Packdienste-Ausfahren von Paketen IPH und Wiesbaden"
      }
    ],
    "id": "067",
    "new_site_code": "betrieb_067",
    "new_acl_code": "CHEMFIDENCE",
    "site_codes": [
      "chemfidence",
      "chemfidence_services"
    ],
    "names": [
      "Chemfidence Services GmbH",
      "Chemfidence"
    ],
    "acl_codes": [
      "CHEMFIDENCE"
    ]
  },
  {
    "name": "Umicore GmbH & Co. KG",
    "areas": [
      {
        "number": "1-070-0094",
        "name": "Flaschenspülloop"
      }
    ],
    "id": "070",
    "new_site_code": "betrieb_070",
    "new_acl_code": "UMICORE",
    "site_codes": [
      "umicore"
    ],
    "names": [
      "Umicore GmbH & Co. KG",
      "Umicore"
    ],
    "acl_codes": [
      "UMICORE"
    ]
  },
  {
    "name": "Bayer AG CropScience Division GmbH Knapsack",
    "areas": [
      {
        "number": "1-071-0095",
        "name": "Abfüllung von Pflanzenschutzmitttel"
      }
    ],
    "id": "071",
    "new_site_code": "betrieb_071",
    "new_acl_code": "BAYERKNAPSACK",
    "site_codes": [
      "bayer_knapsack"
    ],
    "names": [
      "Bayer AG CropScience Division GmbH Knapsack",
      "Bayer Knapsack"
    ],
    "acl_codes": [
      "BAYERKNAPSACK"
    ]
  },
  {
    "name": "Volkswagen AG Wunstorf",
    "areas": [
      {
        "number": "1-072-0096",
        "name": "Bewirtschaftung eines Lagers für VW"
      }
    ],
    "id": "072",
    "new_site_code": "betrieb_072",
    "new_acl_code": "WUN",
    "site_codes": [
      "vw_wunstorf",
      "volkswagen_wunstorf",
      "wunstorf",
      "vw_ag_wunstorf"
    ],
    "names": [
      "Volkswagen AG Wunstorf",
      "VW AG Wunstorf"
    ],
    "acl_codes": [
      "WUN",
      "VW WUNSTORF"
    ]
  },
  {
    "name": "Freimessen",
    "areas": [
      {
        "number": "1-077-0098",
        "name": "Freimessen/Projektauftrag"
      }
    ],
    "id": "077",
    "new_site_code": "betrieb_077",
    "new_acl_code": "FREIMESSEN",
    "site_codes": [
      "freimessen"
    ],
    "names": [
      "Freimessen"
    ],
    "acl_codes": [
      "FREIMESSEN"
    ]
  },
  {
    "name": "Topas Leuna",
    "areas": [
      {
        "number": "1-023-0100",
        "name": "Abfüllung, Reinigung, Intralogistik"
      }
    ],
    "id": "023",
    "new_site_code": "betrieb_023",
    "new_acl_code": "TOPASLEUNA",
    "site_codes": [
      "topas_leuna"
    ],
    "names": [
      "Topas Leuna"
    ],
    "acl_codes": [
      "TOPASLEUNA",
      "TOPAS_LEUNA"
    ]
  }
]
JSON
, true, 512, JSON_THROW_ON_ERROR);
