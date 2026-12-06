# Projekt och platsbesök

Applikationen kräver PHP med PDO MySQL och en MySQL- eller MariaDB-server. För PDF krävs även PHP-tilläggen DOM, mbstring och GD samt Composer.

1. Importera `database.sql`, exempelvis med phpMyAdmin. Skriptet skapar databasen `hrcbyggprojekt`.
2. Kopiera `config.example.php` till `config.php` och ange databasuppgifterna.
3. Generera ett lösenordshash med PHP. I PowerShell med XAMPP installerat i `C:\xampp`:

   ```powershell
   & 'C:\xampp\php\php.exe' -r "echo password_hash(readline('Lösenord: '), PASSWORD_DEFAULT), PHP_EOL;"
   ```

   Om `php` finns i din sökväg kan du i stället använda:

   ```text
   php -r "echo password_hash(readline('Lösenord: '), PASSWORD_DEFAULT), PHP_EOL;"
   ```

   Klistra in resultatet som `password_hash` i `config.php`. Alla använder samma lösenord; det finns inga separata användarkonton. Filen `config.php` är undantagen från Git.
4. Kör `composer install --no-dev` i `admin` för att installera PDF-biblioteket. Vid publicering måste även den genererade `vendor`-katalogen finnas på servern.
5. Starta Apache och MySQL och öppna `http://localhost/hrcbyggprojekt/admin/`.

För en befintlig installation från före projektfältens tillägg: säkerhetskopiera databasen och importera `migration_project_details.sql` en gång med applikationens databas vald i phpMyAdmin. Befintliga projekt och platsbesök behålls. En ny installation som använder den aktuella `database.sql` ska inte köra migreringen.

För en befintlig installation som redan har projektfält men saknar textfält för villkor i startbeskedet: säkerhetskopiera databasen och importera `migration_start_notice_conditions.sql` en gång. Nya installationer ska inte köra migreringen.

För en befintlig installation som ska spara status och kommentarer för villkor i startbesked: säkerhetskopiera databasen och importera `migration_visit_start_notice_conditions.sql` en gång. Nya installationer ska inte köra migreringen.

För en befintlig installation som ska spara arbetsmiljöplanens status och datum: säkerhetskopiera databasen och importera `migration_visit_work_environment.sql` en gång. Nya installationer ska inte köra migreringen.

För en befintlig installation som ska spara BAS-P och BAS-U: säkerhetskopiera databasen och importera `migration_visit_bas_roles.sql` en gång. Nya installationer ska inte köra migreringen.

För en befintlig installation som ska spara kommentarer om arbetsmiljö: säkerhetskopiera databasen och importera `migration_visit_work_environment_comment.sql` en gång. Nya installationer ska inte köra migreringen.

För en befintlig installation som ska spara kontrollplan PBL: säkerhetskopiera databasen och importera `migration_visit_control_plan.sql` en gång. Nya installationer ska inte köra migreringen.

För en befintlig installation som ska spara anmärkning för kontrollplan PBL: säkerhetskopiera databasen och importera `migration_visit_control_plan_remark.sql` en gång. Nya installationer ska inte köra migreringen.

För en befintlig installation som ska spara dokumenterade egenkontroller för projektering: säkerhetskopiera databasen och importera `migration_visit_design_checks.sql` en gång. Nya installationer ska inte köra migreringen.

För en befintlig installation som ska spara dokumenterade egenkontroller för produktion: säkerhetskopiera databasen och importera `migration_visit_production_checks.sql` en gång. Nya installationer ska inte köra migreringen.

För en befintlig installation från före deltagarfältens tillägg: säkerhetskopiera databasen och importera även `migration_visit_details.sql` en gång. Nya installationer ska inte köra migreringen. Äldre protokoll saknar sparade projektuppgifter och deltagare; dessa kan inte återskapas säkert i efterhand.

För en befintlig installation från före klimatfältens tillägg: säkerhetskopiera databasen och importera `migration_visit_weather.sql` en gång. Nya installationer ska inte köra migreringen. Klimatförhållanden är valfria och äldre protokoll visar dem som ej angivna.

För en befintlig installation från före strukturerade deltagare: säkerhetskopiera databasen och importera `migration_structured_attendees.sql` en gång. Nya installationer ska inte köra migreringen. Äldre deltagaruppgifter i fritext behålls.

När ett nytt protokoll sparas bevaras projektuppgifterna som de såg ut då. Kontaktuppgifterna för kontrollansvarig och byggherre visas under deltagare. Kontrollansvarigs namn måste vara angivet i projektet och läggs alltid till som deltagare. Ange övriga deltagare med roll, namn, företag och e-post och klicka på Lägg till deltagare för varje person. Deltagarlistan sparas tillsammans med protokollet.

När du väljer ett projekt för ett nytt protokoll fylls fälten i med sparade uppgifter från projektets senaste protokoll. Uppgifter som saknas lämnas tomma och besöksdatumet sätts till dagens datum.

Ange villkor i startbesked med ett villkor per rad i projektuppgifterna. När protokollet skrivs väljer du OK eller EJ OK för varje villkor och kan lägga till en kommentar. Status och kommentarer sparas med platsbesöket.

I rutan Arbetsmiljö väljer du JA eller SAKNAS för arbetsmiljöplanen. Datum visas och krävs när JA är valt; använd Ändra val för att välja SAKNAS i stället. Du kan även ange ansvarig och handläggare för BAS-P respektive BAS-U samt skriva en kommentar om arbetsmiljön.

I rutan Kontrollplan PBL anger du datum för aktuell kontrollplan och väljer JA eller NEJ för om signeringen är i fas med projektet. Vid NEJ krävs även en anmärkning. Uppgifterna sparas med protokollet; äldre protokoll kan sakna dem.

Under Dokumenterade egenkontroller Projektering och Produktion anger du företag/namn för varje projektör respektive entreprenör. Om företag/namn redan är ifyllt läggs en OK-post till direkt vid valet; annars fyller du i uppgiften och klickar på Lägg till. Vid Anm beskriver du även avvikelsen innan du klickar på Lägg till. Egenkontrollerna sparas med protokollet. Äldre protokoll kan sakna företag/namn.

Med Spara och Skriv ut sparas protokollet och öppnas som PDF i en ny flik. Formuläret finns kvar i den ursprungliga fliken; spara det inte igen om du inte vill skapa ett nytt protokoll.

När ett tidigare platsbesök visas kan du välja Visa PDF för utskrift för att öppna protokollet som PDF i en ny flik.

Tidigare platsbesök visas för det valda projektet. De numreras per projekt i den ordning de registrerades och visas med det äldsta besöksdatumet först. Klicka på ett besök för att öppna protokollet i en ny flik.

Byggherren föreslås som deltagare när namn eller kontaktperson finns i projektet. Markera kryssrutan om byggherren inte är närvarande; då visas uppgifterna inte i deltagarlistan. Äldre protokoll visar att byggherrens närvaro inte registrerades.

Använd HTTPS och begränsa åtkomsten till applikationen vid publicering. Inloggningen har ingen central begränsning av lösenordsförsök; skydda den med exempelvis webbserverns åtkomstkontroll eller en reverse proxy med begränsning av inloggningsförsök.
