# Pingvinköltöztető · REST API

**Egyeztetési változat · 2026. december 28.** A négy hitelesítési végpont működik. A többi végpont a közös fejlesztéshez javasolt szerződés. A példák önálló tesztadatok, az azonosítók nem garantált seederértékek.

## Gyors kezdés

1. A Laravel alapcíme helyi fejlesztéskor `http://127.0.0.1:8000/api`. A fejezetekben szereplő útvonalakat ehhez fűzd hozzá. A Windows VM és a telefon saját localhostja nem a fejlesztői gép. Ott az elérhető szervercímet állítsd be.
2. Importáld a [Postman-gyűjteményt](pingvinkoltozteto.postman_collection.json). A baseUrl már tartalmazza az /api részt. A négy működő kérés az első mappában van. A többihez a mentett válaszpéldákat nyisd meg. Az egész gyűjteményt ne futtasd egyszerre, mert törlő kérések is vannak benne.
3. Regisztrálj tesztfiókot vagy jelentkezz be. A gyűjtemény üres token változójába helyben másold a válasz token mezőjét, Bearer előtag nélkül. Valódi tokent ne ments a repóba. Próbáld ki a profil lekérését, majd a kijelentkezést.
4. WPF integrációnál a 2. fejezettel folytasd. A POST /scans válaszából kapott azonosítókat helyettesítsd a minták számai helyére.

## Közös szabályok

- Minden kérésben `Accept: application/json`, JSON törzsnél `Content-Type: application/json`. Védett kérésben `Authorization: Bearer <token>`. A példákban nincs valódi hitelesítő adat.
- Az útvonalakban a számok cserélhető pozitív egész azonosítók. A kérdőjel utáni paraméterek az URL részei. Ahol nincs törzs, ne küldj üres JSON-objektumot. A 204-es választ ne próbáld JSON-ként feldolgozni.
- A válasz data mezője egy objektum vagy lista. Üres listánál data értéke []. Az első változatban a listák nincsenek lapozva. Az időpontok ISO 8601 formátumúak időzónával. A null hiányzó értéket jelöl. A minták mezőtípusai irányadók.
- A „Saját fiók” bármely bejelentkezett szerepkörnek elérhető, kizárólag saját adatokra. Idegen gép vagy szkennelés lekérése ugyanúgy 404, mint a hiányzó rekord. A szerepkörhöz kötött útvonalon hiányzó jogosultság 403.
- Hibánál a kliens a HTTP-kódot és validációkor az errors mező kulcsait használja. A message szövege változhat. A 401 után a védett művelethez új belépés szükséges. A 429 után várj a Retry-After fejlécben jelzett ideig.

## Tartalom

- [1. Hitelesítés](#group-1) · 4 végpont
- [2. WPF és saját gépek](#group-2) · 5 végpont
- [3. Disztróválasztó](#group-3) · 3 végpont
- [4. Mobilos útmutatók és haladás](#group-4) · 4 végpont
- [5. Céges nézet](#group-5) · 3 végpont
- [6. Adminisztráció és programkatalógus](#group-6) · 21 végpont
- [Hibaválaszok és egyeztetendő döntések](#errors)

<a id="group-1"></a>

## 1. Hitelesítés

**Működik.** A szerződést a backend/routes/api.php, az AuthController és a UserResource határozza meg. A token a válasz gyökerében van, a profil a data alatt. A minta token szándékosan érvénytelen. A kliens a kapott tokent használja, kijelentkezés után törölje a helyi példányát.

A jelenlegi profilban nincs role és company_id. A migrációk után mindhárom profilválaszban tervezett kiegészítés a role (user, company_admin vagy admin) és a company_id (pozitív egész vagy null). A jogosultságokat mindig a szerver ellenőrzi.

### POST /auth/register

**Nyilvános** · A név és az e-mail legfeljebb 255 karakter. Az e-mail egyedi. Legalább 8 karakteres jelszó és azonos megerősítés kell. A role és a company_id még null értékkel sem küldhető. Hibás adat → 422. Percenként 5 kérés.

**Kérés**

```json
{
  "name": "Demo Anna",
  "email": "anna@example.test",
  "password": "demo-pass-123",
  "password_confirmation": "demo-pass-123"
}
```

**Válasz · 201**

```json
{
  "data": {
    "id": 7,
    "name": "Demo Anna",
    "email": "anna@example.test",
    "created_at": "2026-12-28T10:00:00+00:00"
  },
  "token": "1|EXAMPLE_ONLY"
}
```

### POST /auth/login

**Nyilvános** · Kötelező az érvényes formátumú e-mail és a jelszó. Hibás formátum → 422, hibás azonosítás → 401. Percenként 10 kérés. Minden sikeres belépés külön tokent hoz létre.

**Kérés**

```json
{
  "email": "anna@example.test",
  "password": "demo-pass-123"
}
```

**Válasz · 200**

```json
{
  "data": {
    "id": 7,
    "name": "Demo Anna",
    "email": "anna@example.test",
    "created_at": "2026-12-28T10:00:00+00:00"
  },
  "token": "1|EXAMPLE_ONLY"
}
```

### GET /auth/me

**Saját fiók** · A tokenhez tartozó felhasználó publikus mezői. A jelszó és a token nincs a profilban.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": {
    "id": 7,
    "name": "Demo Anna",
    "email": "anna@example.test",
    "created_at": "2026-12-28T10:00:00+00:00"
  }
}
```

### POST /auth/logout

**Saját fiók** · Csak az aktuális tokent vonja vissza. A többi eszköz bejelentkezve marad.

**Kérés** · Nincs törzs.

**Válasz · 204** · Nincs törzs.


<a id="group-2"></a>

## 2. WPF és saját gépek

**Tervezet.** Balázs első integrációs próbája a login → scans → report → logout sorrend. A WPF a JSON-mezőket snake_case néven küldje, a C# tulajdonságneveket szükség esetén JsonPropertyName attribútummal rendelje hozzájuk. A feltöltés válaszában a data.id a szkennelés, a data.device_id a gép azonosítója. A riport webes útvonala még egyeztetendő. A böngésző a saját munkamenetét használja, a WPF ne tegyen tokent az URL-be.

**Feltöltési szabályok**

- A scanner_version nem üres szöveg. A device minden mintabeli kulcsa kötelező. A machine_guid 36 karakteres, kötőjeles UUID. A verziók és az os_build szövegek. A tpm_version lehet null. A két logikai mező JSON boolean. A Win11-kompatibilitást a WPF számolja.
- A cpu_cores, ram_mb és storage_total_gb pozitív egész. A storage_free_gb egész 0 és storage_total_gb között. A RAM átváltásánál 1024 MB = 1 GB. A kliens ne küldjön fájlneveket, elérési utakat, felhasználóazonosítót, pontszámot vagy katalógusazonosítót.
- A software legalább egy elemű tömb. A detected_name nem üres, egy feltöltésben egyedi (szóközök levágása után, kis- és nagybetűtől függetlenül). A detected_version szöveg vagy null. Az üres vagy ismétlődő lista 422. A WPF előre vonja össze az azonos neveket.
- Egy tranzakcióban frissül vagy létrejön a saját devices sor, majd új scans és scan_software sorok készülnek. Más fiókhoz tartozó GUID → 409, tulajdonosváltás nélkül. Hiba esetén nincs részleges mentés. Minden sikeres POST új előzményt hoz létre. Időtúllépésnél újraküldés előtt ellenőrizd az előzményeket.
- Az illesztés iránya detected_name LIKE software.match_pattern. Több találat esetén javasolt a legtöbb literális karaktert tartalmazó minta, egyezéskor a kisebb id. Ismeretlen programnál a software_id null, a név megmarad.

### POST /scans

**Saját fiók** · Új szkennelés mentése. Az első és az ismételt feltöltés is 201. Ha nincs megfelelő disztró, a recommended_distro_id null.

**Kérés**

```json
{
  "scanner_version": "0.1.0",
  "device": {
    "machine_guid": "c623239c-56ac-4524-9264-962000a1a342",
    "hostname": "DEMO-PC",
    "os_name": "Windows 10 Pro",
    "os_build": "19045",
    "cpu_model": "Intel Core i5-6500",
    "cpu_cores": 4,
    "ram_mb": 8192,
    "storage_total_gb": 512,
    "storage_free_gb": 178,
    "gpu_model": "Intel HD Graphics 530",
    "tpm_version": null,
    "secure_boot_capable": true,
    "win11_compatible": false
  },
  "software": [
    {
      "detected_name": "VLC media player",
      "detected_version": "3.0.21"
    },
    {
      "detected_name": "Microsoft 365 Apps",
      "detected_version": "16.0"
    },
    {
      "detected_name": "Demo Editor",
      "detected_version": null
    }
  ]
}
```

**Válasz · 201**

```json
{
  "data": {
    "id": 42,
    "device_id": 12,
    "scanner_version": "0.1.0",
    "readiness_score": 73,
    "recommended_distro_id": 1,
    "created_at": "2026-12-28T10:00:00+00:00"
  }
}
```

### GET /devices

**Saját fiók** · A saját gépek rövid listája. A latest_scan szkennelés nélkül null. A web a ram_mb alapján előtöltheti a kérdőívet.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": [
    {
      "id": 12,
      "hostname": "DEMO-PC",
      "ram_mb": 8192,
      "win11_compatible": false,
      "latest_scan": {
        "id": 42,
        "device_id": 12,
        "scanner_version": "0.1.0",
        "readiness_score": 73,
        "recommended_distro_id": 1,
        "created_at": "2026-12-28T10:00:00+00:00"
      }
    }
  ]
}
```

### GET /devices/12

**Saját fiók** · A 12 helyén device_id áll. A gép aktuális hardveradatai. A korábbi hardverállapotot a séma nem tárolja.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": {
    "id": 12,
    "machine_guid": "c623239c-56ac-4524-9264-962000a1a342",
    "hostname": "DEMO-PC",
    "os_name": "Windows 10 Pro",
    "os_build": "19045",
    "cpu_model": "Intel Core i5-6500",
    "cpu_cores": 4,
    "ram_mb": 8192,
    "storage_total_gb": 512,
    "storage_free_gb": 178,
    "gpu_model": "Intel HD Graphics 530",
    "tpm_version": null,
    "secure_boot_capable": true,
    "win11_compatible": false
  }
}
```

### GET /devices/12/scans

**Saját fiók** · A gép előzményei created_at, majd id szerint csökkenően. A legelső elem a legújabb.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": [
    {
      "id": 42,
      "device_id": 12,
      "scanner_version": "0.1.0",
      "readiness_score": 73,
      "recommended_distro_id": 1,
      "created_at": "2026-12-28T10:00:00+00:00"
    }
  ]
}
```

### GET /scans/42/report

**Saját fiók** · A 42 helyén scan_id áll. A tárolt pontszám a programonkénti legjobb értékelések átlagának húszszorosa, egészre kerekítve. Itt (5 + 4 + 2) / 3 × 20 ≈ 73. Az ismeretlen 2 pont, az ismert none 0. Párosítás nélküli ismert programra átmenetileg 2 pontot javaslunk. A solutions minden lehetőséget felsorol értékelés szerint csökkenően. A wine és none esetében linux_app = null. A readiness_score pillanatkép, a current_rating és a megoldások az aktuális katalógusból jönnek, így később eltérhetnek. Törölt disztrónál recommended_distro = null.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": {
    "scan": {
      "id": 42,
      "device_id": 12,
      "scanner_version": "0.1.0",
      "readiness_score": 73,
      "recommended_distro_id": 1,
      "created_at": "2026-12-28T10:00:00+00:00"
    },
    "recommended_distro": {
      "id": 1,
      "name": "Linux Mint",
      "slug": "linux-mint"
    },
    "software": [
      {
        "detected_name": "VLC media player",
        "detected_version": "3.0.21",
        "software_id": 8,
        "current_rating": 5,
        "solutions": [
          {
            "solution_type": "native",
            "compatibility_rating": 5,
            "notes": null,
            "linux_app": {
              "id": 2,
              "name": "VLC",
              "description": "Médialejátszó",
              "license": "open_source",
              "website_url": "https://www.videolan.org/",
              "flatpak_id": "org.videolan.VLC",
              "is_web_app": false
            }
          }
        ]
      },
      {
        "detected_name": "Microsoft 365 Apps",
        "detected_version": "16.0",
        "software_id": 4,
        "current_rating": 4,
        "solutions": [
          {
            "solution_type": "alternative",
            "compatibility_rating": 4,
            "notes": "A makrókat külön ellenőrizni kell.",
            "linux_app": {
              "id": 3,
              "name": "LibreOffice",
              "description": "Irodai programcsomag",
              "license": "open_source",
              "website_url": "https://www.libreoffice.org/",
              "flatpak_id": "org.libreoffice.LibreOffice",
              "is_web_app": false
            }
          }
        ]
      },
      {
        "detected_name": "Demo Editor",
        "detected_version": null,
        "software_id": null,
        "current_rating": 2,
        "solutions": []
      }
    ]
  }
}
```


<a id="group-3"></a>

## 3. Disztróválasztó

**Tervezet.** A web a listából építi az összehasonlítást. A kérdőív eredménye előnézet, nem írja át egyetlen korábbi szkennelés ajánlását sem. A nehézség, Windows-hasonlóság és játékérték 1–5 közötti egész. A release_model értéke fixed, lts vagy rolling, a target_audience home, business vagy both.

### GET /distros

**Nyilvános** · Az összes disztró teljes adatokkal. A minta egyetlen rekordot mutat.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": [
    {
      "id": 1,
      "name": "Linux Mint",
      "slug": "linux-mint",
      "based_on": "Ubuntu",
      "default_desktop": "Cinnamon",
      "release_model": "fixed",
      "target_audience": "both",
      "difficulty": 1,
      "windows_likeness": 5,
      "gaming_score": 3,
      "min_ram_gb": 2,
      "commercial_support": false,
      "description": "Kezdőbarát asztali rendszer.",
      "website_url": "https://linuxmint.com/"
    }
  ]
}
```

### GET /distros/1

**Nyilvános** · Egy disztró id alapján. Ismeretlen azonosító → 404.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": {
    "id": 1,
    "name": "Linux Mint",
    "slug": "linux-mint",
    "based_on": "Ubuntu",
    "default_desktop": "Cinnamon",
    "release_model": "fixed",
    "target_audience": "both",
    "difficulty": 1,
    "windows_likeness": 5,
    "gaming_score": 3,
    "min_ram_gb": 2,
    "commercial_support": false,
    "description": "Kezdőbarát asztali rendszer.",
    "website_url": "https://linuxmint.com/"
  }
}
```

### POST /distros/recommendation

**Nyilvános** · Minden mező kötelező. Az audience home vagy business, ram_mb pozitív egész, windows_likeness 1–5, release_preference stable vagy latest. A többi mező boolean. A RAM, célközönség és igényelt támogatás kötelező szűrő. A játék, hasonlóság és kiadási mód rangsorol. Ha nincs találat, recommended null és ranked_ids üres. A pontos súlyozás még nyitott.

**Kérés**

```json
{
  "audience": "home",
  "ram_mb": 8192,
  "gaming": false,
  "windows_likeness": 5,
  "release_preference": "stable",
  "requires_support": false
}
```

**Válasz · 200**

```json
{
  "data": {
    "recommended": {
      "id": 1,
      "name": "Linux Mint",
      "slug": "linux-mint"
    },
    "ranked_ids": [
      1
    ]
  }
}
```


<a id="group-4"></a>

## 4. Mobilos útmutatók és haladás

**Tervezet.** Az útmutató tartalma közös, a pipák a bejelentkezett felhasználóhoz tartoznak. A rövid, kétlépéses példa csak a JSON alakját mutatja. A tervezett Mint útmutatók 8 és 7 lépésesek. A webes átállási checklist egyelőre külön, helyi lista, a jelenlegi sémában csak az útmutató lépéseinek van felhasználónkénti tárolása.

### GET /guides?distro_id=1&install_type=dual_boot

**Saját fiók** · Mindkét szűrő elhagyható. Az install_type dual_boot vagy replace_windows. Hibás szűrő → 422. Törölt disztrónál distro_id null.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": [
    {
      "id": 5,
      "distro_id": 1,
      "title": "Linux Mint a Windows mellett",
      "install_type": "dual_boot",
      "description": "Előkészítés",
      "estimated_minutes": 20,
      "completed_steps": 1,
      "total_steps": 2
    }
  ]
}
```

### GET /guides/5

**Saját fiók** · Az 5 a guide_id. A lépések step_number szerint növekvően érkeznek. A completed_at null, ha még nincs pipa. Az image_path relatív útvonal vagy null.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": {
    "id": 5,
    "distro_id": 1,
    "title": "Linux Mint a Windows mellett",
    "install_type": "dual_boot",
    "description": "Előkészítés",
    "estimated_minutes": 20,
    "completed_steps": 1,
    "total_steps": 2,
    "steps": [
      {
        "id": 31,
        "step_number": 1,
        "title": "Biztonsági mentés",
        "content": "Ellenőrizd a mentett fájlokat.",
        "warning": "Csak ellenőrzött mentéssel folytasd.",
        "image_path": null,
        "completed_at": "2026-12-28T10:00:00+00:00"
      },
      {
        "id": 32,
        "step_number": 2,
        "title": "Telepítőkép",
        "content": "Keresd meg a disztró letöltési oldalát.",
        "warning": null,
        "image_path": null,
        "completed_at": null
      }
    ]
  }
}
```

### PUT /guide-steps/32/completion

**Saját fiók** · Kipipálás. Ismétléskor megmarad az első időpont. A 32 a lépés id-ja, nem a sorszáma. Az összesítés az adott útmutatóra vonatkozik. A guide_step_user összetett kulcsa védi a pár egyediségét.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": {
    "guide_step_id": 32,
    "completed_at": "2026-12-28T10:05:00+00:00",
    "completed_steps": 2,
    "total_steps": 2
  }
}
```

### DELETE /guide-steps/32/completion

**Saját fiók** · Pipa visszavonása. Hiányzó pipa esetén is sikeres. A 32 a lépés id-ja, nem a sorszáma. Az összesítés az adott útmutatóra vonatkozik. A guide_step_user összetett kulcsa védi a pár egyediségét.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": {
    "guide_step_id": 32,
    "completed_at": null,
    "completed_steps": 1,
    "total_steps": 2
  }
}
```


<a id="group-5"></a>

## 5. Céges nézet

**Tervezet.** A szerver a bejelentkezett company_admin saját company_id értékét használja. A kliens nem választhat céget. Hiányzó cég vagy más szerepkör → 403. A kimutatás külön demóadatokat használ. Gépenként csak a legfrissebb szkennelés számít, azonos időpontnál a nagyobb id dönt.

### GET /company/summary

**company_admin** · A gépszám minden céges gépet tartalmaz. Az átlagból kimaradnak a még nem szkennelt gépek. Szkennelés hiányában az átlag null. A példában (77 + 92 + 80) / 3 = 83.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": {
    "company_id": 1,
    "name": "Demo Könyvelőiroda Kft.",
    "device_count": 3,
    "win11_incompatible_count": 2,
    "average_readiness_score": 83
  }
}
```

### GET /company/devices

**company_admin** · A céges gépek állapota. Szkennelés nélkül a latest_scan_id és readiness_score null. A lista nem ad hozzáférést mások privát riportjához.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": [
    {
      "id": 1,
      "hostname": "KONYVELO-PC01",
      "win11_compatible": false,
      "latest_scan_id": 1,
      "readiness_score": 77
    },
    {
      "id": 2,
      "hostname": "KONYVELO-PC02",
      "win11_compatible": false,
      "latest_scan_id": 3,
      "readiness_score": 92
    },
    {
      "id": 3,
      "hostname": "KONYVELO-LAPTOP",
      "win11_compatible": true,
      "latest_scan_id": 4,
      "readiness_score": 80
    }
  ]
}
```

### GET /company/license-costs

**company_admin** · Becsült jelenlegi költség, nem garantált megtakarítás. Előfizetésnél programonként különböző géptulajdonosokat, egyszeri licencnél különböző gépeket számolunk. Az éves és egyszeri összeget nem adjuk össze. Az ingyenes tételek költsége nulla, az ismeretleneket külön számoljuk. Az árak fiktív mintaértékek.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": {
    "annual_huf": 72000,
    "one_time_huf": 20000,
    "unknown_installations": 1,
    "items": [
      {
        "software_id": 4,
        "name": "Microsoft 365",
        "license_model": "subscription",
        "unit_cost_huf": 36000,
        "unit": "user",
        "quantity": 2,
        "total_huf": 72000
      },
      {
        "software_id": 6,
        "name": "Demo CAD",
        "license_model": "one_time",
        "unit_cost_huf": 20000,
        "unit": "device",
        "quantity": 1,
        "total_huf": 20000
      }
    ]
  }
}
```


<a id="group-6"></a>

## 6. Adminisztráció és programkatalógus

**Tervezet.** Minden útvonal admin szerepkört kér. A műveletek önálló példák, a törléseket ne futtasd végig egymás után. A POST minden bemutatott mezőt kér az id kivételével. A PATCH legalább egy módosítható mezőt kér, a többi érték változatlan. Az összevont rekordnak kell érvényesnek lennie. A szerver adja az id-t és kezeli az időbélyegeket. Nem létező hivatkozás vagy sérült egyediség → 422.

- A kategória, a Windows-program és a Linux-alkalmazás neve saját táblájában egyedi. A match_pattern SQL LIKE minta. A license_model free esetén license_cost_huf null, one_time és subscription esetén nemnegatív egész forint.
- A Linux-licenc open_source, freeware vagy proprietary. A flatpak_id egyedi szöveg vagy null. A website_url webcím, az is_web_app boolean.
- A solution_type native, alternative vagy web esetén létező linux_app_id kell. A wine és none értéknél kötelező a null. A compatibility_rating egész 0–5, none esetén csak 0. A notes lehet null. A backend null esetén is ellenőrzi a (software_id, linux_app_id, solution_type) egyediséget. A MySQL egyedi kulcsa önmagában több nullt is átenged.
- A disztrók és útmutatók szerkesztésére ebben a körben nincs admin felület. Ezeket a seederek töltik fel.

### GET /admin/unknown-software

**admin** · A katalógusban még nem szereplő nevek összesítve, gép- és fiókadatok nélkül. Felvételhez használd a POST /admin/software végpontot. A régi scan_software sorokat nem írjuk át. A lista kihagyja az azóta illeszkedő neveket.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": [
    {
      "detected_name": "Demo Editor",
      "occurrences": 1
    }
  ]
}
```

### GET /admin/categories

**admin** · Kategória – teljes lista. A példában egy rekord szerepel.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": [
    {
      "id": 1,
      "name": "Irodai programok"
    }
  ]
}
```

### POST /admin/categories

**admin** · Kategória létrehozása.

**Kérés**

```json
{
  "name": "Irodai programok"
}
```

**Válasz · 201**

```json
{
  "data": {
    "id": 1,
    "name": "Irodai programok"
  }
}
```

### GET /admin/categories/1

**admin** · Kategória lekérése a saját id alapján.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": {
    "id": 1,
    "name": "Irodai programok"
  }
}
```

### PATCH /admin/categories/1

**admin** · Kategória részleges módosítása.

**Kérés**

```json
{
  "name": "Irodai alkalmazások"
}
```

**Válasz · 200**

```json
{
  "data": {
    "id": 1,
    "name": "Irodai alkalmazások"
  }
}
```

### DELETE /admin/categories/1

**admin** · Kategória törlése. Hivatkozó program esetén 409. Előbb át kell sorolni a programokat.

**Kérés** · Nincs törzs.

**Válasz · 204** · Nincs törzs.

### GET /admin/software

**admin** · Windows-program – teljes lista. A példában egy rekord szerepel.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": [
    {
      "id": 4,
      "category_id": 1,
      "name": "Microsoft 365",
      "publisher": "Microsoft",
      "match_pattern": "Microsoft 365%",
      "license_model": "subscription",
      "license_cost_huf": 36000
    }
  ]
}
```

### POST /admin/software

**admin** · Windows-program létrehozása.

**Kérés**

```json
{
  "category_id": 1,
  "name": "Microsoft 365",
  "publisher": "Microsoft",
  "match_pattern": "Microsoft 365%",
  "license_model": "subscription",
  "license_cost_huf": 36000
}
```

**Válasz · 201**

```json
{
  "data": {
    "id": 4,
    "category_id": 1,
    "name": "Microsoft 365",
    "publisher": "Microsoft",
    "match_pattern": "Microsoft 365%",
    "license_model": "subscription",
    "license_cost_huf": 36000
  }
}
```

### GET /admin/software/4

**admin** · Windows-program lekérése a saját id alapján.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": {
    "id": 4,
    "category_id": 1,
    "name": "Microsoft 365",
    "publisher": "Microsoft",
    "match_pattern": "Microsoft 365%",
    "license_model": "subscription",
    "license_cost_huf": 36000
  }
}
```

### PATCH /admin/software/4

**admin** · Windows-program részleges módosítása.

**Kérés**

```json
{
  "license_cost_huf": 39000
}
```

**Válasz · 200**

```json
{
  "data": {
    "id": 4,
    "category_id": 1,
    "name": "Microsoft 365",
    "publisher": "Microsoft",
    "match_pattern": "Microsoft 365%",
    "license_model": "subscription",
    "license_cost_huf": 39000
  }
}
```

### DELETE /admin/software/4

**admin** · Windows-program törlése. A párosítások törlődnek. A scan_software.software_id null lesz, a felismert név és a tárolt pontszám megmarad.

**Kérés** · Nincs törzs.

**Válasz · 204** · Nincs törzs.

### GET /admin/linux-apps

**admin** · Linux-alkalmazás – teljes lista. A példában egy rekord szerepel.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": [
    {
      "id": 3,
      "name": "LibreOffice",
      "description": "Irodai programcsomag",
      "license": "open_source",
      "website_url": "https://www.libreoffice.org/",
      "flatpak_id": "org.libreoffice.LibreOffice",
      "is_web_app": false
    }
  ]
}
```

### POST /admin/linux-apps

**admin** · Linux-alkalmazás létrehozása.

**Kérés**

```json
{
  "name": "LibreOffice",
  "description": "Irodai programcsomag",
  "license": "open_source",
  "website_url": "https://www.libreoffice.org/",
  "flatpak_id": "org.libreoffice.LibreOffice",
  "is_web_app": false
}
```

**Válasz · 201**

```json
{
  "data": {
    "id": 3,
    "name": "LibreOffice",
    "description": "Irodai programcsomag",
    "license": "open_source",
    "website_url": "https://www.libreoffice.org/",
    "flatpak_id": "org.libreoffice.LibreOffice",
    "is_web_app": false
  }
}
```

### GET /admin/linux-apps/3

**admin** · Linux-alkalmazás lekérése a saját id alapján.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": {
    "id": 3,
    "name": "LibreOffice",
    "description": "Irodai programcsomag",
    "license": "open_source",
    "website_url": "https://www.libreoffice.org/",
    "flatpak_id": "org.libreoffice.LibreOffice",
    "is_web_app": false
  }
}
```

### PATCH /admin/linux-apps/3

**admin** · Linux-alkalmazás részleges módosítása.

**Kérés**

```json
{
  "description": "Dokumentumok és táblázatok szerkesztése."
}
```

**Válasz · 200**

```json
{
  "data": {
    "id": 3,
    "name": "LibreOffice",
    "description": "Dokumentumok és táblázatok szerkesztése.",
    "license": "open_source",
    "website_url": "https://www.libreoffice.org/",
    "flatpak_id": "org.libreoffice.LibreOffice",
    "is_web_app": false
  }
}
```

### DELETE /admin/linux-apps/3

**admin** · Linux-alkalmazás törlése. A hozzá tartozó párosítások is törlődnek.

**Kérés** · Nincs törzs.

**Válasz · 204** · Nincs törzs.

### GET /admin/software-alternatives

**admin** · Párosítás – teljes lista. A példában egy rekord szerepel.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": [
    {
      "id": 9,
      "software_id": 4,
      "linux_app_id": 3,
      "solution_type": "alternative",
      "compatibility_rating": 4,
      "notes": "A makrókat külön ellenőrizni kell."
    }
  ]
}
```

### POST /admin/software-alternatives

**admin** · Párosítás létrehozása.

**Kérés**

```json
{
  "software_id": 4,
  "linux_app_id": 3,
  "solution_type": "alternative",
  "compatibility_rating": 4,
  "notes": "A makrókat külön ellenőrizni kell."
}
```

**Válasz · 201**

```json
{
  "data": {
    "id": 9,
    "software_id": 4,
    "linux_app_id": 3,
    "solution_type": "alternative",
    "compatibility_rating": 4,
    "notes": "A makrókat külön ellenőrizni kell."
  }
}
```

### GET /admin/software-alternatives/9

**admin** · Párosítás lekérése a saját id alapján.

**Kérés** · Nincs törzs.

**Válasz · 200**

```json
{
  "data": {
    "id": 9,
    "software_id": 4,
    "linux_app_id": 3,
    "solution_type": "alternative",
    "compatibility_rating": 4,
    "notes": "A makrókat külön ellenőrizni kell."
  }
}
```

### PATCH /admin/software-alternatives/9

**admin** · Párosítás részleges módosítása.

**Kérés**

```json
{
  "compatibility_rating": 3
}
```

**Válasz · 200**

```json
{
  "data": {
    "id": 9,
    "software_id": 4,
    "linux_app_id": 3,
    "solution_type": "alternative",
    "compatibility_rating": 3,
    "notes": "A makrókat külön ellenőrizni kell."
  }
}
```

### DELETE /admin/software-alternatives/9

**admin** · Párosítás törlése. Csak a kiválasztott kapcsolat törlődik. A két program megmarad.

**Kérés** · Nincs törzs.

**Válasz · 204** · Nincs törzs.

<a id="errors"></a>

## Hibaválaszok

**401 · Hibás belépés**

```json
{
  "message": "Invalid credentials."
}
```

**401 · Hiányzó vagy visszavont token**

```json
{
  "message": "Unauthenticated."
}
```

**403 · Tiltott szerepkör**

```json
{
  "message": "Forbidden."
}
```

**404 · Nem elérhető erőforrás**

```json
{
  "message": "Resource not found."
}
```

**409 · Másik fiókhoz tartozó gép**

```json
{
  "message": "Device already registered."
}
```

**409 · Használatban lévő kategória**

```json
{
  "message": "Category is in use."
}
```

**422 · Hibás regisztráció**

```json
{
  "message": "The email has already been taken.",
  "errors": {
    "email": [
      "The email has already been taken."
    ]
  }
}
```

**422 · Hibás WPF-adatok**

```json
{
  "message": "Invalid scan data.",
  "errors": {
    "device.storage_free_gb": [
      "Free space exceeds total storage."
    ],
    "software.0.detected_name": [
      "A program name is required."
    ]
  }
}
```

**429 · Kéréskorlát**

```json
{
  "message": "Too Many Attempts."
}
```

**500 · Váratlan szerverhiba**

```json
{
  "message": "Server Error"
}
```

## Egyeztetés Gergő és Balázs között

| Döntés | Javaslat | Mi múlik rajta? |
|---|---|---|
| Felhasználói migráció | A meglévő users táblát bővítsük. A role alapértéke user, company_id alapértéke null. Maradjon a Sanctum personal_access_tokens táblája. | A regisztráció jelenleg csak három mezőt ment. |
| Hiányzó leltáradatok | Csak a TPM és a programverzió lehessen null a feltöltésben. Ellenőrizzük, hogy a WPF minden más adatot tényleg ki tud-e olvasni. | Az adatbázis nullázhatósága és a 422-es hibák. |
| Üres lista és hiányzó párosítás | Üres lista esetén 422, ismert, de még nem értékelt programnál 2 pont. | Az átlag mindig számolható legyen. |
| Disztróajánlás | Közös rangsorolás a kérdőívhez és a szkenneléshez. Utóbbinál külön rögzíteni kell az alapértékeket, mert a WPF nem küld kérdőívet. | Azonos adatokhoz reprodukálható ajánlás kell. |
| Licencbecslés | A gép tulajdonosát tekintsük az előfizetőnek. | Megosztott gépen ez becslés. |
| WPF → web | A riportoldal URL-jét a webes útvonalak véglegesítésekor rögzítsük. | A JSON-végpont és a böngészőben megnyitandó oldal külön cím. |

### Első közös próba a megvalósítás után

- Azonos GUID kétszeri beküldése ugyanazzal a fiókkal egy gépet, két szkennelést és a háromprogramos mintával hat leltári sort eredményezzen.
- A riportban ellenőrizzétek a 73 pontot, az ismeretlen program nevét és a null software_id értéket. Ehhez a mintában szereplő 5 és 4 pontos katalógusbejegyzések kellenek.
- Második fiókkal a feltöltés legyen 409, az első fiók riportjának lekérése 404. Ellenőrizzétek, hogy az eredeti tulajdonos és az előzmények változatlanok.
- Kétszeri kipipálás után csak egy guide_step_user sor maradjon. A céges példánál a 77 → 92 újraszkennelésből csak a 92 kerüljön a 83 pontos átlagba.
