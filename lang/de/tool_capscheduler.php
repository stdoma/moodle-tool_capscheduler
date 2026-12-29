<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * German language strings of the capability scheduler.
 *
 * @package    tool_capscheduler
 * @category   string
 * @copyright  2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['bulk_apply'] = 'Anwenden';
$string['bulk_choose'] = 'Aktion wählen …';
$string['bulk_count'] = '{$a} ausgewählt';
$string['bulk_done'] = '{$a->action}: {$a->count} Job(s) bearbeitet.';
$string['bulk_folder'] = 'Zielordner';
$string['bulk_intro'] = 'Die Aktion wird für die folgenden Jobs ausgeführt. Übersprungene Jobs bleiben unverändert.';
$string['bulk_noaction'] = 'Keiner der ausgewählten Jobs kann bearbeitet werden.';
$string['bulk_nojs'] = 'Aktionen für mehrere Jobs benötigen JavaScript. Bitte nutzen Sie stattdessen die Aktionen der einzelnen Jobs.';
$string['bulk_noselection'] = 'Keine Jobs ausgewählt.';
$string['bulk_result'] = 'Ergebnis';
$string['bulk_skip_active'] = 'bereits aktiv';
$string['bulk_skip_archived'] = 'archiviert';
$string['bulk_skip_inactive'] = 'bereits inaktiv';
$string['bulk_skip_notarchived'] = 'nicht archiviert';
$string['bulk_skip_precheck'] = 'Fehler im Precheck';
$string['bulk_skip_requirements'] = 'Ziel, Regel oder anstehender Termin fehlt';
$string['bulk_skip_reverse'] = 'Reverse-Jobs werden nicht exportiert.';
$string['bulk_skipped'] = '{$a} Job(s) übersprungen:';
$string['bulk_title'] = '{$a->action}: {$a->count} Job(s)';
$string['bulk_willprocess'] = 'Wird bearbeitet';
$string['bulk_willprocess_warnings'] = 'Wird bearbeitet (Warnungen im Precheck)';
$string['bulk_willskip'] = 'Übersprungen: {$a}';
$string['bulk_withselected'] = 'Mit ausgewählten Jobs';

$string['capscheduler:view'] = 'Zeitgesteuerte Berechtigungsänderungen ansehen';

$string['cli_cancelled'] = 'Abgebrochen, der Job wurde nicht ausgeführt.';
$string['cli_confirm'] = 'Den Job „{$a}“ jetzt ausführen?';
$string['cli_help'] = 'Listet die Jobs des Berechtigungsplaners auf, zeigt den Precheck eines Jobs oder führt einen Job aus.

Ein Job wird hier ausgeführt wie mit „Jetzt ausführen“ in der Jobliste: unabhängig von seinem Zeitplan,
auch wenn er inaktiv ist, aber nicht, wenn der Precheck Fehler findet. Archivierte Jobs können nicht laufen.

Optionen:
-l, --list             Jobs auflisten, die nicht archiviert sind: ID, Status, nächster Lauf, Name und Ordner
-i, --id=ID            Der Job für --precheck und --run
-p, --precheck         Precheck des Jobs anzeigen: Anzahlen, Fehler und Warnungen
-a, --all              Mit --precheck oder --run: alle Einträge des Prechecks anzeigen
-r, --run              Job ausführen; zeigt zuerst den Precheck und fragt nach einer Bestätigung
-n, --non-interactive  Mit --run: ohne Nachfrage ausführen
-h, --help             Diese Hilfe anzeigen

Exit-Codes: 0 = erledigt, 1 = ungültige Optionen oder ungültiger Job, 2 = Precheck mit Fehlern oder Lauf nicht erfolgreich

Beispiele:
$ php public/admin/tool/capscheduler/cli/run_job.php --list
$ php public/admin/tool/capscheduler/cli/run_job.php --id=5 --precheck --all
$ sudo -u www-data php public/admin/tool/capscheduler/cli/run_job.php --id=5 --run --non-interactive';
$string['cli_idrequired'] = 'Wählen Sie den Job mit --id aus, siehe --help.';
$string['cli_nojobs'] = 'Es gibt keine Jobs, die nicht archiviert sind.';

$string['description_show'] = 'Details anzeigen';

$string['error_cannotactivate'] = 'Der Job kann nicht aktiviert werden. Er braucht mindestens ein Ziel, eine Regel und einen Zeitplan mit einem anstehenden Termin und darf nicht archiviert sein.';
$string['error_capabilityinvalid'] = 'Diese Capability existiert nicht.';
$string['error_capabilitynotincontext'] = 'Diese Capability kann auf der Zielebene des Jobs nicht überschrieben werden.';
$string['error_contextinvalid'] = 'Der gewählte Kursbereich bzw. Kurs existiert nicht.';
$string['error_contextlevel'] = 'Der gewählte Kontext passt nicht zur Zielebene des Jobs.';
$string['error_duplicatepattern'] = 'Dieser Job enthält dieses Muster bereits.';
$string['error_duplicaterule'] = 'Dieser Job enthält bereits eine Regel für diese Rolle und Capability.';
$string['error_duplicatetarget'] = 'Dieser Job enthält diesen Kursbereich bzw. Kurs bereits.';
$string['error_enddate'] = 'Das Enddatum muss nach dem Startdatum liegen.';
$string['error_folderinvalid'] = 'Der gewählte Ordner existiert nicht.';
$string['error_folderparent'] = 'Ordner können nur auf einer Ebene angelegt werden.';
$string['error_holidayday'] = 'Bitte wählen Sie einen gültigen Tag.';
$string['error_holidayexists'] = 'Dieser Tag ist bereits in der Liste der Feiertage.';
$string['error_holidayfile'] = 'Die Datei ist keine iCalendar-Datei (.ics) oder enthält keine Termine.';
$string['error_holidaypast'] = 'Bitte wählen Sie heute oder einen Tag in der Zukunft.';
$string['error_intervaldays'] = 'Bitte ein Intervall von mindestens einem Tag angeben.';
$string['error_intervaltime'] = 'Bitte eine gültige Uhrzeit angeben.';
$string['error_jobarchived'] = 'Der Job ist archiviert und kann nur angesehen werden. Stellen Sie ihn zuerst wieder her, um ihn zu ändern.';
$string['error_jobinvalid'] = 'Der Job existiert nicht.';
$string['error_jobnotarchived'] = 'Nur archivierte Jobs können gelöscht werden. Archivieren Sie den Job zuerst.';
$string['error_maxdelaytask'] = 'Die maximale Verzögerung darf nicht kürzer sein als das Intervall des geplanten Vorgangs ({$a}), sonst würde der Job nie ausgeführt. Geben Sie hier oder in den Plugin-Einstellungen eine längere Verzögerung an oder lassen Sie den geplanten Vorgang öfter laufen.';
$string['error_nameempty'] = 'Bitte einen Namen angeben.';
$string['error_nomanage'] = 'Nur Administrator/innen können Jobs, Ordner und Feiertage ändern, Jobs ausführen oder Läufe rückgängig machen.';
$string['error_patternempty'] = 'Das Muster muss mindestens ein Zeichen außer * und ? enthalten.';
$string['error_patternfield'] = 'Kursbereiche können nur über ihre ID-Nummer gesucht werden.';
$string['error_patternlength'] = 'Das Muster darf nicht länger als 255 Zeichen sein.';
$string['error_recipients'] = 'Bitte wählen Sie mindestens eine Person aus oder wählen Sie die globalen Empfänger/innen.';
$string['error_reverseduplicate'] = 'Reverse-Jobs können nicht dupliziert werden: Ihre Einträge gehören zu einem Lauf ihres ursprünglichen Jobs.';
$string['error_reverseexport'] = 'Reverse-Jobs werden nicht exportiert: Ihre Einträge gehören zu den Kursbereichen und Kursen dieser Website.';
$string['error_reversejobcontent'] = 'Reverse-Jobs haben keine Ziele oder Regeln, sondern Einträge aus einem Lauf ihres ursprünglichen Jobs.';
$string['error_roleinvalid'] = 'Die gewählte Rolle existiert nicht.';
$string['error_runlocked'] = 'Der Job wird gerade schon ausgeführt. Bitte versuchen Sie es später erneut.';
$string['error_runtimes'] = 'Bitte geben Sie mindestens einen Termin an.';
$string['error_startdate'] = 'Bitte geben Sie ein Startdatum für das Intervall an.';

$string['event_folder_created'] = 'Ordner angelegt';
$string['event_folder_deleted'] = 'Ordner gelöscht';
$string['event_folder_updated'] = 'Ordner geändert';
$string['event_job_activated'] = 'Job aktiviert';
$string['event_job_archived'] = 'Job archiviert';
$string['event_job_created'] = 'Job angelegt';
$string['event_job_deactivated'] = 'Job deaktiviert';
$string['event_job_deleted'] = 'Job gelöscht';
$string['event_job_duplicated'] = 'Job dupliziert';
$string['event_job_exported'] = 'Job exportiert';
$string['event_job_imported'] = 'Job importiert';
$string['event_job_restored'] = 'Job wiederhergestellt';
$string['event_job_updated'] = 'Job-Einstellungen geändert';
$string['event_reverse_updated'] = 'Einträge eines Reverse-Jobs entfernt';
$string['event_rules_updated'] = 'Regeln eines Jobs geändert';
$string['event_run_completed'] = 'Lauf eines Jobs beendet';
$string['event_schedule_updated'] = 'Zeitplan eines Jobs geändert';
$string['event_targets_updated'] = 'Ziele eines Jobs geändert';

$string['folder_add'] = 'Ordner hinzufügen';
$string['folder_bulkdeleteconfirm'] = 'Möchten Sie die ausgewählten Ordner ({$a->count}) wirklich löschen? Ihre Jobs ({$a->jobs}) bleiben erhalten und werden aus den Ordnern herausgenommen.';
$string['folder_bulkdeleted'] = 'Gelöschte Ordner: {$a}';
$string['folder_deleteconfirm'] = 'Möchten Sie den Ordner „{$a->name}“ wirklich löschen? Seine Jobs ({$a->jobs}) bleiben erhalten und werden aus dem Ordner herausgenommen.';
$string['folder_deleted'] = 'Der Ordner wurde gelöscht.';
$string['folder_description'] = 'Beschreibung';
$string['folder_edit'] = 'Ordner bearbeiten';
$string['folder_jobs'] = 'Jobs';
$string['folder_name'] = 'Name';
$string['folder_none'] = 'Es gibt noch keine Ordner.';
$string['folder_saved'] = 'Der Ordner wurde gespeichert.';
$string['folder_withselected'] = 'Mit ausgewählten Ordnern';
$string['folders'] = 'Ordner';
$string['folders_manage'] = 'Ordner verwalten';

$string['history'] = 'Verlauf';
$string['history_back'] = 'Zurück zum Verlauf';
$string['history_col_capability'] = 'Recht';
$string['history_col_change'] = 'Änderung';
$string['history_col_duration'] = 'Dauer';
$string['history_col_role'] = 'Rolle';
$string['history_col_started'] = 'Gestartet';
$string['history_col_target'] = 'Ziel';
$string['history_col_trigger'] = 'Ausgelöst durch';
$string['history_details'] = 'Änderungen anzeigen';
$string['history_empty'] = 'Der Job wurde noch nicht ausgeführt.';
$string['history_lastrun'] = 'Zuletzt: {$a->time} – {$a->status}';
$string['history_nochanges'] = 'Für diesen Lauf wurden keine Änderungen protokolliert.';
$string['history_purged'] = 'Die einzelnen Änderungen dieses Laufs wurden am Ende der Aufbewahrungsfrist gelöscht.';
$string['history_run_title'] = 'Lauf vom {$a}';
$string['history_showall'] = 'Alle {$a} Änderungen anzeigen';
$string['history_targetmissing'] = 'gelöscht (Kontext {$a})';
$string['history_title'] = 'Verlauf: {$a}';
$string['history_toggle'] = 'Änderungen ein- oder ausblenden';

$string['holiday_add'] = 'Feiertag hinzufügen';
$string['holiday_added'] = 'Der Feiertag wurde hinzugefügt.';
$string['holiday_allyears'] = 'Alle Jahre';
$string['holiday_bulkdeleteconfirm'] = 'Möchten Sie die ausgewählten Feiertage ({$a->count}) wirklich löschen?';
$string['holiday_bulkdeleted'] = 'Gelöschte Feiertage: {$a}';
$string['holiday_bulkupdated'] = 'Geänderte Feiertage: {$a}';
$string['holiday_day'] = 'Tag';
$string['holiday_dayformat'] = '%a, %d. %b %Y';
$string['holiday_deleteconfirm'] = 'Möchten Sie den Feiertag am {$a} wirklich löschen?';
$string['holiday_deleted'] = 'Der Feiertag wurde gelöscht.';
$string['holiday_disable'] = 'Nicht berücksichtigen';
$string['holiday_enable'] = 'Berücksichtigen';
$string['holiday_enabled'] = 'Berücksichtigt';
$string['holiday_enabled_short'] = 'Ber.';
$string['holiday_file'] = 'Kalenderdatei';
$string['holiday_file_help'] = 'Eine iCalendar-Datei (.ics) mit den Feiertagen, z. B. von einem Feiertagskalender heruntergeladen oder aus Outlook oder Google Kalender exportiert. Jeder Termin wird als Feiertag übernommen; mehrtägige Termine werden tageweise übernommen.';
$string['holiday_import'] = 'Kalenderdatei importieren';
$string['holiday_import_apply'] = 'Importieren';
$string['holiday_import_done'] = 'Importierte Feiertage: {$a}';
$string['holiday_import_intro'] = 'Laden Sie eine iCalendar-Datei (.ics) hoch. Vor dem Import sehen Sie eine Vorschau und wählen, welche neuen Tage berücksichtigt werden. Tage am Wochenende sind gekennzeichnet und nicht angehakt: Sie zählen ohnehin nicht und werden nur importiert, wenn Sie sie anhaken. Tage, die bereits in der Liste stehen, bleiben unverändert.';
$string['holiday_import_isknown'] = 'Bereits in der Liste – bleibt unverändert';
$string['holiday_import_isnew'] = 'Neu';
$string['holiday_import_nodate'] = '„{$a}“ hat kein gültiges Datum und wurde übersprungen.';
$string['holiday_import_nonew'] = 'Die Datei enthält keine neuen Tage.';
$string['holiday_import_preview'] = 'Vorschau des Imports';
$string['holiday_import_repeating'] = '„{$a}“ ist ein Serientermin; nur sein erster Tag wurde übernommen.';
$string['holiday_import_status'] = 'Status';
$string['holiday_import_toolong'] = '„{$a->name}“ dauert länger als {$a->max} Tage; nur die ersten {$a->max} Tage wurden übernommen.';
$string['holiday_name'] = 'Name';
$string['holiday_updated'] = 'Der Feiertag wurde geändert.';
$string['holiday_weekend'] = 'Wochenende – zählt ohnehin nicht';
$string['holiday_withselected'] = 'Mit ausgewählten Feiertagen';
$string['holiday_year'] = 'Jahr';
$string['holidays'] = 'Feiertage';
$string['holidays_intro'] = 'An berücksichtigten Feiertagen und am Wochenende werden keine Vorwarnungen gesendet: Die Vorwarnung kommt dann am Werktag davor. Vergangene Tage werden automatisch gelöscht.';
$string['holidays_none'] = 'Es gibt noch keine Feiertage. Fügen Sie einen Tag hinzu oder importieren Sie eine Kalenderdatei.';

$string['import_done'] = '{$a} Job(s) importiert. Importierte Jobs sind inaktiv: Bitte prüfen und aktivieren Sie sie.';
$string['import_error_empty'] = 'Die Datei enthält keine Jobs.';
$string['import_error_format'] = 'Die Datei ist kein Export des Berechtigungsplaners.';
$string['import_error_name'] = 'Der Job hat keinen Namen.';
$string['import_error_reverse'] = 'Reverse-Jobs werden nicht importiert. Sie entstehen über die Option „Reverse-Job anlegen“ ihres Jobs.';
$string['import_error_targetlevel'] = 'Die Zielebene des Jobs ist unbekannt.';
$string['import_error_version'] = 'Die Datei hat die Formatversion {$a}, die diese Version des Plugins nicht lesen kann.';
$string['import_file'] = 'Exportdatei';
$string['import_file_help'] = 'Eine mit dem Berechtigungsplaner exportierte Datei (JSON), von diesem oder einem anderen System. Der nächste Schritt zeigt eine Vorschau; gespeichert wird erst nach Ihrer Bestätigung.';
$string['import_folder_new'] = 'Neuen Ordner „{$a}“ anlegen';
$string['import_intro'] = 'Prüfen Sie, was für jeden Job auf diesem System gefunden wurde. Nicht gefundene Ziele und Regeln werden weggelassen. Importierte Jobs sind inaktiv, es ändert sich also nichts, bis Sie sie aktivieren.';
$string['import_job'] = 'Importieren';
$string['import_job_text'] = 'Diesen Job importieren';
$string['import_nofile'] = 'Die hochgeladene Datei wurde nicht gefunden. Bitte laden Sie sie erneut hoch.';
$string['import_noname'] = '(ohne Name)';
$string['import_notfound'] = 'nicht gefunden';
$string['import_pattern_unusable'] = 'Muster nicht verwendbar';
$string['import_preview'] = 'Vorschau des Imports';
$string['import_rule_unusable'] = 'Rolle oder Recht nicht gefunden';
$string['import_warn_exists'] = 'Ein Job mit diesem Namen existiert bereits.';
$string['import_warn_notarget'] = 'Keines der Ziele wurde auf diesem System gefunden.';
$string['import_warn_schedule'] = 'Der Zeitplan konnte nicht gelesen werden. Der Job wird ohne Zeitplan importiert.';

$string['job_action_disabled'] = '{$a->action} ({$a->reason})';
$string['job_activate'] = 'Aktivieren';
$string['job_activate_requirements'] = 'Der Job braucht mindestens ein Ziel, eine Regel und einen Zeitplan mit einem anstehenden Termin, bevor er aktiviert werden kann.';
$string['job_activateconfirm'] = 'Möchten Sie den Job „{$a}“ wirklich aktivieren? Seine Berechtigungsänderungen werden dann gemäß Zeitplan ausgeführt.';
$string['job_activated'] = 'Der Job „{$a}“ wurde aktiviert.';
$string['job_add'] = 'Job anlegen';
$string['job_archive'] = 'Archivieren';
$string['job_archiveconfirm'] = 'Möchten Sie den Job „{$a}“ wirklich archivieren? Der Job wird deaktiviert und ins Archiv verschoben.';
$string['job_archived'] = 'Der Job „{$a}“ wurde archiviert.';
$string['job_archivednotice'] = 'Dieser Job ist archiviert. Er kann nur angesehen werden; stellen Sie ihn wieder her, um ihn zu ändern.';
$string['job_copyname'] = 'Kopie von {$a}';
$string['job_createreverse'] = 'Reverse-Job anlegen';
$string['job_createreverse_help'] = 'Ist die Option aktiv, wird nach dem nächsten erfolgreichen Lauf dieses Jobs ein inaktiver Reverse-Job angelegt. Er stellt die Berechtigungen wieder her, die vor diesem Lauf galten, und zwar je Kursbereich bzw. Kurs; enthalten sind nur die Berechtigungen, die der Lauf geändert hat. Er wird wie ein normaler Job geplant und aktiviert. Nach dem Anlegen wird diese Option wieder abgeschaltet; aktivieren Sie sie erneut, um einen Reverse-Job zu einem späteren Lauf zu erhalten. Sie werden benachrichtigt, wenn ein Reverse-Job angelegt wurde.';
$string['job_deactivate'] = 'Deaktivieren';
$string['job_deactivateconfirm'] = 'Möchten Sie den Job „{$a}“ wirklich deaktivieren? Bis zur erneuten Aktivierung werden keine weiteren Änderungen ausgeführt. Bereits durchgeführte Änderungen bleiben bestehen.';
$string['job_deactivated'] = 'Der Job „{$a}“ wurde geändert und ist jetzt deaktiviert. Bitte prüfen und erneut aktivieren.';
$string['job_deactivatedmanually'] = 'Der Job „{$a}“ wurde deaktiviert.';
$string['job_delete'] = 'Löschen';
$string['job_deleteconfirm'] = 'Möchten Sie den Job „{$a}“ wirklich endgültig löschen? Seine Ziele, Regeln und sein Verlauf werden ebenfalls gelöscht. Was geändert wurde, bleibt in den Moodle-Logs nachvollziehbar.';
$string['job_deleted'] = 'Der Job „{$a}“ wurde gelöscht.';
$string['job_description'] = 'Beschreibung';
$string['job_duplicate'] = 'Duplizieren';
$string['job_duplicateconfirm'] = 'Möchten Sie den Job „{$a}“ wirklich duplizieren? Die Kopie wird inaktiv angelegt und zum Bearbeiten geöffnet.';
$string['job_duplicated'] = 'Der Job „{$a}“ wurde dupliziert. Bitte prüfen Sie die Kopie und aktivieren Sie sie.';
$string['job_edit'] = 'Job bearbeiten';
$string['job_enddate'] = 'Enddatum';
$string['job_export'] = 'Exportieren';
$string['job_folder'] = 'Ordner';
$string['job_folder_filter'] = 'Nur die Jobs dieses Ordners anzeigen';
$string['job_folder_help'] = 'Ordner, in dem der Job in der Jobliste angezeigt wird. Ordner dienen nur der Übersicht: Das Verschieben in einen anderen Ordner ändert weder Ziele, Regeln noch Zeitplan und deaktiviert den Job nicht.';
$string['job_folder_none'] = 'Kein Ordner';
$string['job_import'] = 'Jobs importieren';
$string['job_intervaldays'] = 'Intervall in Tagen';
$string['job_intervaldays_help'] = 'Der Job läuft am Startdatum und danach jeweils nach dieser Anzahl von Tagen, immer zur selben Uhrzeit. 1 bedeutet täglich, 7 wöchentlich.';
$string['job_intervaltime'] = 'Uhrzeit';
$string['job_maxdelay'] = 'Maximale Verzögerung';
$string['job_maxdelay_global'] = 'Wenn deaktiviert, gilt die globale Einstellung (aktuell {$a}).';
$string['job_maxdelay_help'] = 'Kann ein geplanter Lauf nicht innerhalb dieser Zeit starten, wird er als verpasst markiert und nicht ausgeführt. Deaktiviert lassen, um die globale Einstellung zu verwenden.';
$string['job_move'] = 'In Ordner verschieben';
$string['job_name'] = 'Name';
$string['job_navigation'] = 'Wechseln zu';
$string['job_nextrun'] = 'Nächste Ausführung';
$string['job_recipientmode'] = 'Benachrichtigungen an';
$string['job_recipientmode_add'] = 'Globale Empfänger/innen und folgende Personen';
$string['job_recipientmode_global'] = 'Nur globale Empfänger/innen';
$string['job_recipientmode_help'] = 'Wer über diesen Job benachrichtigt wird. Die globalen Empfänger/innen werden in den Einstellungen des Plugins festgelegt. Der Job kann zusätzlich weitere Personen benachrichtigen oder statt der globalen Empfänger/innen nur eigene Personen. Kann keine der Personen des Jobs mehr benachrichtigt werden, gehen die Benachrichtigungen an die globalen Empfänger/innen, damit nichts verloren geht. Eine Änderung der Empfänger/innen deaktiviert den Job.';
$string['job_recipientmode_replace'] = 'Nur folgende Personen, statt der globalen Empfänger/innen';
$string['job_recipients'] = 'Personen';
$string['job_recipients_global'] = 'Globale Empfänger/innen ({$a->setting}): {$a->names}';
$string['job_recipients_globalall'] = 'Globale Empfänger/innen ({$a->setting}): alle Administrator/innen – {$a->names}';
$string['job_recipients_help'] = 'Auswählbar sind Administrator/innen sowie Nutzer/innen mit dem Recht „Zeitgesteuerte Berechtigungsänderungen ansehen“ (tool/capscheduler:view) im Systemkontext. Das Recht wird über eine Rollenzuweisung im Systemkontext vergeben.

Personen, die nicht mehr benachrichtigt werden können, z. B. weil sie gelöscht oder gesperrt wurden oder das Recht nicht mehr haben, werden übersprungen und in der Liste markiert. Ist keine der Personen mehr übrig, gehen die Benachrichtigungen an die globalen Empfänger/innen, damit nichts verloren geht.';
$string['job_recipients_invalid'] = '(kann nicht mehr benachrichtigt werden)';
$string['job_recipients_invalidnote'] = 'Einige der ausgewählten Personen können nicht mehr benachrichtigt werden: Sie existieren nicht mehr oder haben das Recht nicht mehr. Bitte prüfen Sie die Liste.';
$string['job_recipients_none'] = 'Keine Personen ausgewählt';
$string['job_recipients_setting'] = 'Plugin-Einstellung';
$string['job_restore'] = 'Wiederherstellen';
$string['job_restored'] = 'Der Job „{$a}“ wurde wiederhergestellt. Er ist inaktiv und muss erneut aktiviert werden.';
$string['job_run'] = 'Jetzt ausführen';
$string['job_run_missing'] = 'Ziel oder Regel fehlt';
$string['job_runtime'] = 'Termin {no}';
$string['job_runtimes'] = 'Termine';
$string['job_runtimes_add'] = '{no} weitere Termine hinzufügen';
$string['job_runtimes_help'] = 'Setzen Sie bei jedem Termin, zu dem der Job laufen soll, das Häkchen „Aktivieren“. Termine ohne Häkchen werden beim Speichern ignoriert. Vergangene Termine bleiben in der Liste, für die nächste Ausführung zählen aber nur künftige.';
$string['job_saved'] = 'Der Job „{$a}“ wurde gespeichert.';
$string['job_schedule'] = 'Zeitplan';
$string['job_schedule_daily'] = 'Täglich um {$a}';
$string['job_schedule_ended'] = 'Intervall beendet';
$string['job_schedule_everyndays'] = 'Alle {$a->days} Tage um {$a->time}';
$string['job_schedule_listopen'] = 'Feste Termine · {$a->open} von {$a->total} offen';
$string['job_schedule_listpast'] = 'Alle Termine vergangen';
$string['job_schedule_noend'] = 'Kein Enddatum';
$string['job_schedule_none'] = 'Kein Zeitplan';
$string['job_schedule_until'] = 'bis {$a}';
$string['job_scheduletype'] = 'Art des Zeitplans';
$string['job_scheduletype_help'] = 'Wann der Job automatisch ausgeführt wird. Ohne Zeitplan läuft der Job nur, wenn er manuell gestartet wird. Mit einem Intervall läuft er ab dem Startdatum alle n Tage zur angegebenen Uhrzeit; ein Lauf am Enddatum findet noch statt. Mit festen Terminen läuft er zu jedem der angegebenen Zeitpunkte. Alle Zeiten beziehen sich auf die Zeitzone der Website. Eine Änderung des Zeitplans deaktiviert den Job.';
$string['job_scheduletype_interval'] = 'Intervall';
$string['job_scheduletype_list'] = 'Feste Termine';
$string['job_scheduletype_none'] = 'Kein Zeitplan (nur manuelle Ausführung)';
$string['job_select'] = 'Job „{$a}“ auswählen';
$string['job_startdate'] = 'Startdatum';
$string['job_status'] = 'Status';
$string['job_status_active'] = 'Aktiv';
$string['job_status_active_short'] = 'a';
$string['job_status_inactive'] = 'Inaktiv';
$string['job_status_inactive_short'] = 'i';
$string['job_status_short'] = 'St.';
$string['job_targetlevel'] = 'Zielebene';
$string['job_targetlevel_course'] = 'Kurse';
$string['job_targetlevel_course_short'] = 'K';
$string['job_targetlevel_coursecat'] = 'Kursbereiche';
$string['job_targetlevel_coursecat_short'] = 'KB';
$string['job_targetlevel_help'] = 'Legt fest, ob die Ziele dieses Jobs Kursbereiche oder einzelne Kurse sind. In einem Kursbereich gesetzte Berechtigungen werden an alle Unterbereiche und Kurse darin vererbt.';
$string['job_targetlevel_locked'] = 'Die Zielebene kann nicht mehr geändert werden, weil der Job bereits Ziele oder Regeln hat.';
$string['job_targetlevel_short'] = 'ZE';
$string['job_view'] = 'Job ansehen';
$string['job_viewonly'] = 'Sie können die Jobs ansehen und exportieren. Ändern, aktivieren oder ausführen können sie nur Administrator/innen.';
$string['job_warnmode'] = 'Vorwarnung';
$string['job_warnmode_global'] = 'Globale Einstellung verwenden (aktuell: {$a})';
$string['job_warnmode_help'] = 'Ob vor einem geplanten Lauf eine Benachrichtigung mit dem Precheck-Ergebnis gesendet wird. Vorwarnungen werden nie am Wochenende oder an Feiertagen gesendet. Fällt der Zeitpunkt auf einen solchen Tag, wird die Vorwarnung am Werktag davor gesendet.';
$string['job_warnmode_off'] = 'Nie';
$string['job_warnmode_on'] = 'Immer';
$string['jobs'] = 'Jobs';

$string['list_more'] = '… und {$a} weitere';

$string['message_invalidrecipients'] = 'Hinweis: Einige der Personen, die über den Job {$a} benachrichtigt werden sollen, können nicht mehr benachrichtigt werden. Bitte prüfen Sie die Empfänger/innen der Benachrichtigungen des Jobs.';
$string['message_prewarning'] = 'Der Job {$a->link} läuft am {$a->time}. Ergebnis des Prechecks zum jetzigen Zeitpunkt:';
$string['message_prewarning_changed'] = 'Der Ausführungszeitpunkt hat sich geändert: Die zuvor gesendete Vorwarnung war für {$a}.';
$string['message_prewarning_error'] = 'Der Lauf würde abgebrochen, es würde nichts geändert. Bitte prüfen Sie den Job vor dem Lauf.';
$string['message_prewarning_joberrors'] = 'Zusätzlich hat der Job als Ganzes {$a} Fehler, z. B. keine Ziele oder keine Regeln.';
$string['message_prewarning_precheck'] = 'Precheck anzeigen';
$string['message_prewarning_subject'] = 'Berechtigungsplaner: „{$a->name}“ läuft am {$a->time}';
$string['message_prewarning_subject_changed'] = '(Zeitpunkt geändert)';
$string['message_prewarning_subject_error'] = 'ACHTUNG – Berechtigungsplaner: „{$a->name}“ würde am {$a->time} abgebrochen';
$string['message_prewarning_subject_warning'] = 'Bitte prüfen – Berechtigungsplaner: „{$a->name}“ läuft am {$a->time} mit Warnungen';
$string['message_prewarning_warning'] = 'Der Lauf wird ausgeführt, aber einige Änderungen haben eventuell nicht die gewünschte Wirkung. Bitte prüfen Sie die Warnungen vor dem Lauf.';
$string['message_reversecreated'] = 'Der Job {$a->original} ist gelaufen und hat {$a->count} Berechtigung(en) geändert. Dafür wurde der inaktive Reverse-Job {$a->reverse} angelegt, der die Berechtigungen von vor diesem Lauf wiederherstellen kann. Er läuft erst, wenn Sie seinen Zeitplan einstellen und ihn aktivieren.';
$string['message_reversecreated_subject'] = 'Berechtigungsplaner: Reverse-Job zu „{$a}“ angelegt – bitte planen';
$string['message_runproblem_aborted'] = 'Der Lauf des Jobs {$a} wurde abgebrochen, weil der Precheck Fehler gefunden hat. Es wurde nichts geändert.';
$string['message_runproblem_deactivated'] = 'Der Job wurde nach {$a} fehlgeschlagenen oder abgebrochenen Läufen in Folge automatisch deaktiviert. Er läuft erst wieder, wenn er aktiviert wird.';
$string['message_runproblem_failed'] = 'Der Lauf des Jobs {$a} ist fehlgeschlagen.';
$string['message_runproblem_history'] = 'Verlauf anzeigen';
$string['message_runproblem_missed'] = 'Der Job {$a->link} konnte zu folgenden Zeitpunkten nicht innerhalb der maximalen Verzögerung von {$a->maxdelay} starten. Es wurde nichts geändert:';
$string['message_runproblem_missed_cron'] = 'Bitte prüfen Sie, ob der Cron regelmäßig läuft und der geplante Vorgang aktiviert ist.';
$string['message_runproblem_origin'] = 'Ausgelöst durch: {$a}';
$string['message_runproblem_scheduled'] = 'Geplanter Zeitpunkt: {$a}';
$string['message_runproblem_started'] = 'Gestartet: {$a}';
$string['message_runproblem_subject_aborted'] = 'ABGEBROCHEN – Berechtigungsplaner: „{$a}“ wurde abgebrochen';
$string['message_runproblem_subject_deactivated'] = '(Job deaktiviert)';
$string['message_runproblem_subject_failed'] = 'FEHLER – Berechtigungsplaner: „{$a}“ ist fehlgeschlagen';
$string['message_runproblem_subject_missed'] = 'Verpasst – Berechtigungsplaner: „{$a}“ wurde nicht ausgeführt';
$string['message_targetdeleted_cleaned'] = 'Der Kursbereich bzw. Kurs „{$a}“ wurde in Moodle gelöscht. Er wurde automatisch aus den folgenden Jobs entfernt, es ist nichts weiter zu tun.';
$string['message_targetdeleted_deactivated'] = '– deaktiviert, da kein Ziel mehr übrig ist';
$string['message_targetdeleted_kept'] = 'Der Kursbereich bzw. Kurs „{$a}“ wurde in Moodle gelöscht. Er ist Ziel der folgenden Jobs. Er bleibt in den Jobs und wird bei der Ausführung mit Warnung übersprungen. Bitte prüfen Sie die Jobs und entfernen Sie das Ziel.';
$string['message_targetdeleted_subject'] = 'Berechtigungsplaner: „{$a}“ wurde gelöscht';
$string['messageprovider:prewarning'] = 'Vorwarnung vor einem geplanten Lauf';
$string['messageprovider:reversecreated'] = 'Reverse-Job angelegt';
$string['messageprovider:runproblem'] = 'Fehlgeschlagener, abgebrochener oder verpasster Lauf';
$string['messageprovider:targetdeleted'] = 'Ein Ziel eines Jobs wurde in Moodle gelöscht';

$string['pattern_add'] = 'Muster hinzufügen';
$string['pattern_added'] = 'Das Muster wurde hinzugefügt.';
$string['pattern_deleteconfirm'] = 'Soll das Muster „{$a}“ wirklich aus diesem Job entfernt werden? Der Job wird dabei deaktiviert.';
$string['pattern_deleted'] = 'Das Muster wurde entfernt.';
$string['pattern_field'] = 'Vergleichen mit';
$string['pattern_field_help'] = 'Legt fest, ob das Muster mit der ID-Nummer oder dem Kurznamen der Kurse verglichen wird.

**Wichtig:** Kurzname und ID-Nummer eines Kurses können standardmäßig auch die Trainer/innen des Kurses ändern (Rechte moodle/course:changeshortname und moodle/course:changeidnumber). Wer das darf, kann einen Kurs so umbenennen, dass ein Muster ihn findet oder nicht mehr findet. Für Jobs, bei denen das nicht passieren darf, wählen Sie die Kurse direkt aus, nutzen Sie einen Job für Kursbereiche (deren ID-Nummer nur Manager/innen ändern können) oder entziehen Sie Trainer/innen diese Rechte. Der Precheck und die Vorwarnung zeigen, welche Kurse ein Muster im jeweiligen Moment findet.';
$string['pattern_field_idnumber'] = 'ID-Nummer';
$string['pattern_field_shortname'] = 'Kurzname';
$string['pattern_intro'] = 'Ein Muster fügt alle Kursbereiche bzw. Kurse der ganzen Website hinzu, deren ID-Nummer (bei Kursen auch: Kurzname) dazu passt. Es wird bei jedem Precheck und jedem Lauf neu aufgelöst, später angelegte Bereiche oder Kurse sind also auch dabei. Namen werden nie verglichen.';
$string['pattern_label'] = '{$a->pattern} ({$a->field})';
$string['pattern_matches'] = 'Zurzeit gefunden';
$string['pattern_nomatch'] = 'Zurzeit nichts gefunden';
$string['pattern_pattern'] = 'Muster';
$string['pattern_pattern_help'] = '<code>&#42;</code> steht für beliebig viele Zeichen, auch keines, <code>?</code> für genau ein Zeichen. Beide können an jeder Stelle stehen. Groß- und Kleinschreibung spielt keine Rolle.

Beispiele für die ID-Nummern SMSB-WiSe26 und SMSB-WiSe26-WPM:

* <code>SMSB-WiSe26&#42;</code> findet beide
* <code>&#42;-WiSe26-&#42;</code> findet nur SMSB-WiSe26-WPM
* <code>&#42;WiSe26</code> findet nur SMSB-WiSe26

Für das nächste Semester ändern Sie das Muster einmal, z. B. auf <code>SMSB-SoSe27&#42;</code>.';
$string['pattern_short'] = 'Muster: {$a}';
$string['patterns'] = 'Ziele per Muster';

$string['pluginname'] = 'Berechtigungsplaner';

$string['precheck'] = 'Precheck';
$string['precheck_activate_anyway'] = 'Trotzdem aktivieren';
$string['precheck_activate_blocked'] = 'Beheben Sie zuerst die Fehler, um den Job zu aktivieren.';
$string['precheck_activate_errors'] = 'Der Precheck hat Fehler gefunden. Der Job kann erst aktiviert werden, wenn sie behoben sind.';
$string['precheck_activate_ok'] = 'Der Precheck hat keine Probleme gefunden. Möchten Sie den Job jetzt aktivieren?';
$string['precheck_activate_title'] = 'Job „{$a}“ aktivieren';
$string['precheck_activate_warnings'] = 'Der Precheck hat Warnungen gefunden. Manche Änderungen wirken eventuell nicht wie beabsichtigt. Möchten Sie den Job trotzdem aktivieren?';
$string['precheck_affected'] = '{$a->categories} Kursbereiche, {$a->courses} Kurse';
$string['precheck_affected_course'] = 'Dieser Kurs';
$string['precheck_alltargetsmissing'] = 'Keines der Ziele existiert mehr. Der Job hat nichts mehr zu ändern.';
$string['precheck_capabilitylevel'] = 'Die Berechtigung kann auf der Zielebene des Jobs nicht gesetzt werden.';
$string['precheck_capabilitylevel_short'] = 'Nicht auf der Zielebene';
$string['precheck_capabilitymissing'] = 'Die Berechtigung existiert nicht mehr, z. B. weil ihr Plugin deinstalliert wurde.';
$string['precheck_capabilitymissing_short'] = 'Berechtigung fehlt';
$string['precheck_col_affected'] = 'Betroffen';
$string['precheck_col_current'] = 'Aktueller Wert';
$string['precheck_col_new'] = 'Neuer Wert';
$string['precheck_col_result'] = 'Ergebnis';
$string['precheck_col_target'] = 'Ziel';
$string['precheck_contextlevel'] = 'Das Ziel passt nicht zur Zielebene des Jobs.';
$string['precheck_contextlevel_short'] = 'Falsche Zielebene';
$string['precheck_contextmissing'] = 'Der Kursbereich bzw. Kurs existiert nicht mehr. Er wird bei der Ausführung übersprungen.';
$string['precheck_contextmissing_short'] = 'Bereich bzw. Kurs fehlt';
$string['precheck_filter'] = 'Anzeigen';
$string['precheck_filter_all'] = 'Alle';
$string['precheck_filter_error'] = 'Fehler';
$string['precheck_filter_none'] = 'Keine Einträge für die gewählte Anzeige.';
$string['precheck_filter_ok'] = 'OK';
$string['precheck_filter_problems'] = 'Fehler und Warnungen';
$string['precheck_filter_unchanged'] = 'Unverändert';
$string['precheck_filter_warning'] = 'Warnungen';
$string['precheck_inherited'] = 'Liegt in „{$a}“, das ebenfalls Ziel des Jobs ist: Die Berechtigung wird dort gesetzt und ohnehin vererbt.';
$string['precheck_inherited_short'] = 'Wird von „{$a}“ geerbt';
$string['precheck_intro'] = 'Der Precheck zeigt für jedes Ziel, jede Rolle und jede Capability, was der Job jetzt ändern würde: den aktuellen und den neuen Wert. Er läuft außerdem automatisch mit der Vorwarnung und unmittelbar vor jedem Lauf. Fehler verhindern den Lauf, Warnungen nicht. „Unverändert“ heißt, dass der Wert bereits stimmt.';
$string['precheck_noentries'] = 'Der Reverse-Job hat keine Einträge.';
$string['precheck_noproblems'] = 'Keine Fehler oder Warnungen.';
$string['precheck_norules'] = 'Der Job hat keine Regeln.';
$string['precheck_notargets'] = 'Der Job hat keine Ziele.';
$string['precheck_overridesbelow'] = 'Weiter unten setzen {$a} Override(s) einen anderen Wert und behalten ihn dort.';
$string['precheck_overridesbelow_short'] = '{$a} Override(s) darunter';
$string['precheck_patternsnomatch'] = 'Die Muster des Jobs finden zurzeit keine Kursbereiche bzw. Kurse.';
$string['precheck_prohibitabove'] = 'Die Berechtigung ist weiter oben verboten. „Verbieten“ lässt sich nicht aufheben, diese Änderung bleibt also ohne Wirkung.';
$string['precheck_prohibitabove_short'] = 'Weiter oben verboten';
$string['precheck_reload'] = 'Erneut prüfen';
$string['precheck_reverseconflict'] = 'Die Berechtigung wurde seit dem Lauf des ursprünglichen Jobs geändert (jetzt: {$a->current}, vom Original gesetzt: {$a->expected}). Dieser Eintrag wird übersprungen, die Änderung bleibt erhalten.';
$string['precheck_reverseconflict_short'] = 'Geändert: {$a->current} statt {$a->expected}';
$string['precheck_risks'] = 'Die Berechtigung hat Risiken: {$a}.';
$string['precheck_rolemissing'] = 'Die Rolle existiert nicht mehr.';
$string['precheck_rolemissing_short'] = 'Rolle fehlt';
$string['precheck_rolename_missing'] = 'Gelöschte Rolle (ID {$a})';
$string['precheck_show'] = 'Precheck ansehen';
$string['precheck_showall'] = 'Alle {$a} Fehler und Warnungen anzeigen';
$string['precheck_status_error'] = 'Fehler';
$string['precheck_status_ok'] = 'OK';
$string['precheck_status_unchanged'] = 'Unverändert';
$string['precheck_status_warning'] = 'Warnung';
$string['precheck_summary_error'] = 'Der Precheck hat Fehler gefunden. Der Job kann erst laufen, wenn sie behoben sind.';
$string['precheck_summary_ok'] = 'Der Precheck hat keine Probleme gefunden.';
$string['precheck_summary_warning'] = 'Der Precheck hat Warnungen gefunden. Der Job kann laufen, aber manche Änderungen wirken eventuell nicht wie beabsichtigt.';
$string['precheck_title'] = 'Precheck: {$a}';
$string['precheck_toggle'] = 'Fehler und Warnungen ein- oder ausblenden';
$string['precheck_unchanged'] = 'Der aktuelle Wert entspricht bereits dem Zielwert, es ändert sich nichts.';
$string['precheck_unchanged_short'] = 'Aktueller Wert = Zielwert';

$string['privacy:metadata:core_message'] = 'Das Plugin sendet Mitteilungen an die Empfänger/innen der Jobs: Vorwarnungen, Probleme bei Läufen, gelöschte Ziele und neue Reverse-Jobs.';
$string['privacy:metadata:field_capability'] = 'Das Recht.';
$string['privacy:metadata:field_contextid'] = 'Der Kursbereich oder Kurs.';
$string['privacy:metadata:field_day'] = 'Der Tag.';
$string['privacy:metadata:field_field'] = 'Ob das Muster mit der ID-Nummer oder dem Kurznamen verglichen wird.';
$string['privacy:metadata:field_jobid'] = 'Der Job.';
$string['privacy:metadata:field_jobname'] = 'Der Name des Jobs zum Zeitpunkt des Laufs.';
$string['privacy:metadata:field_name'] = 'Der Name.';
$string['privacy:metadata:field_pattern'] = 'Das Muster.';
$string['privacy:metadata:field_permission'] = 'Die Berechtigung.';
$string['privacy:metadata:field_recipient'] = 'Die Person, die die Mitteilungen des Jobs erhält.';
$string['privacy:metadata:field_roleid'] = 'Die Rolle.';
$string['privacy:metadata:field_runuserid'] = 'Die Person, die den Lauf von Hand gestartet oder einen Lauf rückgängig gemacht hat.';
$string['privacy:metadata:field_timemodified'] = 'Der Zeitpunkt der letzten Änderung.';
$string['privacy:metadata:field_timestarted'] = 'Der Zeitpunkt, zu dem der Lauf begann.';
$string['privacy:metadata:field_usermodified'] = 'Die Person, die den Datensatz zuletzt geändert hat.';
$string['privacy:metadata:tool_capscheduler_folder'] = 'Ordner, in denen die Jobs gruppiert werden.';
$string['privacy:metadata:tool_capscheduler_holiday'] = 'Feiertage, an denen keine Vorwarnungen gesendet werden.';
$string['privacy:metadata:tool_capscheduler_job'] = 'Jobs, die Berechtigungen zu festgelegten Zeiten ändern.';
$string['privacy:metadata:tool_capscheduler_pattern'] = 'Muster der Jobs für Kursbereiche und Kurse.';
$string['privacy:metadata:tool_capscheduler_recipient'] = 'Personen, die die Mitteilungen eines Jobs zusätzlich zu oder statt den globalen Empfänger/innen erhalten.';
$string['privacy:metadata:tool_capscheduler_reverse'] = 'Einträge der Reverse-Jobs: die wiederherzustellenden Berechtigungen.';
$string['privacy:metadata:tool_capscheduler_rule'] = 'Regeln der Jobs: welche Berechtigung für eine Rolle gesetzt wird.';
$string['privacy:metadata:tool_capscheduler_run'] = 'Läufe der Jobs.';
$string['privacy:metadata:tool_capscheduler_target'] = 'Kursbereiche und Kurse, die die Jobs ändern.';
$string['privacy:path:modified'] = 'Letzte Änderungen';
$string['privacy:path:recipients'] = 'Mitteilungen';
$string['privacy:path:runs'] = 'Läufe';

$string['report_entity_job'] = 'Job';
$string['report_jobs'] = 'Jobs';
$string['report_tab_archive'] = 'Archiv';
$string['report_tab_jobs'] = 'Jobs';

$string['reverse'] = 'Reverse-Job';
$string['reverse_bulkdeleteconfirm'] = 'Möchten Sie die ausgewählten Einträge ({$a->count}) wirklich entfernen? Der Reverse-Job wird dadurch deaktiviert.';
$string['reverse_bulkdeleted'] = 'Entfernte Einträge: {$a}';
$string['reverse_deleteconfirm'] = 'Möchten Sie den Eintrag „{$a}“ wirklich entfernen? Der Reverse-Job wird dadurch deaktiviert.';
$string['reverse_deleted'] = 'Der Eintrag wurde entfernt.';
$string['reverse_entries'] = 'Einträge';
$string['reverse_expected'] = 'Vom Original gesetzt';
$string['reverse_intro'] = 'Läuft dieser Reverse-Job, wird jeder Eintrag auf die Berechtigung von vor dem Lauf des ursprünglichen Jobs zurückgesetzt. Ein Eintrag wird nur zurückgesetzt, wenn dort noch die Berechtigung steht, die das Original gesetzt hat; sonst wird er übersprungen, damit zwischenzeitliche Änderungen erhalten bleiben. Einträge können entfernt, aber nicht hinzugefügt werden.';
$string['reverse_jobdescription'] = '<p>Automatisch angelegt aus dem Lauf des Jobs „{$a->name}“ am {$a->date}. Er stellt die Berechtigungen von vor diesem Lauf wieder her.</p>';
$string['reverse_jobname'] = 'Reverse: {$a->name} ({$a->date})';
$string['reverse_jobs'] = 'Reverse-Jobs: {$a}';
$string['reverse_none'] = 'Der Reverse-Job hat keine Einträge.';
$string['reverse_of'] = 'Reverse-Job von: {$a}';
$string['reverse_ofdeleted'] = 'Reverse-Job eines gelöschten Jobs';
$string['reverse_permission'] = 'Wird wiederhergestellt auf';
$string['reverse_run_missing'] = 'Zum Ausführen ist mindestens ein Eintrag nötig.';
$string['reverse_title'] = 'Einträge: {$a}';
$string['reverse_withselected'] = 'Mit ausgewählten Einträgen';

$string['rule_capability'] = 'Capability';
$string['rule_filter'] = 'Filter';
$string['rule_filter_placeholder'] = 'Capability oder Komponente';
$string['rule_filter_rulesonly'] = 'Nur Capabilities mit Regel anzeigen';
$string['rule_intro'] = 'Wählen Sie eine Rolle und legen Sie fest, welche Rechte dieser Job für sie setzen soll. Die Regeln gelten für alle Ziele des Jobs. „Keine Änderung“ bedeutet, dass der Job diese Capability nicht verändert. „{$a->inherit}“ entfernt ein vorhandenes Override im Ziel; dann gilt wieder der Wert von weiter oben. „{$a->prohibit}“ gilt auch in allen Unterbereichen und Kursen und lässt sich dort nicht mehr erlauben.';
$string['rule_nochange'] = 'Keine Änderung';
$string['rule_role'] = 'Rolle';
$string['rule_saved'] = 'Die Regeln wurden gespeichert.';
$string['rule_summary'] = '{$a->role}: {$a->capability} ({$a->permission})';
$string['rule_systemvalue'] = 'Standard';
$string['rule_systemvalue_legend'] = '„Standard“ kennzeichnet den Wert aus der Definition der gewählten Rolle (Systemebene). Zeilen mit einer Regel sind gelb hervorgehoben.';
$string['rules'] = 'Regeln';
$string['rules_title'] = 'Regeln: {$a}';

$string['run_aborted'] = 'Der Job „{$a->name}“ wurde nicht ausgeführt: {$a->message}';
$string['run_change_changed'] = 'geändert';
$string['run_change_error'] = 'fehlgeschlagen';
$string['run_change_skipped'] = 'übersprungen';
$string['run_change_unchanged'] = 'unverändert';
$string['run_done'] = 'Der Job „{$a->name}“ wurde ausgeführt: {$a->changed} Berechtigung(en) geändert, {$a->unchanged} unverändert.';
$string['run_errors'] = 'Der Precheck hat Fehler gefunden. Der Job kann erst ausgeführt werden, wenn sie behoben sind.';
$string['run_failed'] = 'Die Ausführung des Jobs „{$a->name}“ ist fehlgeschlagen. Alle Änderungen dieses Laufs wurden zurückgenommen. Fehler: {$a->message}';
$string['run_intro'] = 'Die Regeln des Jobs werden jetzt auf seine Ziele angewendet, unabhängig vom Zeitplan und auch wenn der Job inaktiv ist. Die Ausführung wird protokolliert.';
$string['run_message_aborted'] = 'Der Precheck hat {$a} Fehler gefunden. Es wurde nichts geändert.';
$string['run_message_deactivated'] = 'Der Job wurde nach {$a} fehlgeschlagenen oder abgebrochenen Läufen in Folge automatisch deaktiviert.';
$string['run_message_interrupted'] = 'Der Lauf wurde unterbrochen, z. B. durch einen Neustart des Servers. Es wurden nur die Änderungen vorgenommen, die in seinen Details aufgeführt sind.';
$string['run_message_missed'] = 'Der Lauf konnte nicht innerhalb der maximalen Verzögerung von {$a} starten. Es wurde nichts geändert.';
$string['run_origin_cli'] = 'Kommandozeile';
$string['run_origin_manual'] = 'Manuell';
$string['run_origin_schedule'] = 'Zeitplan';
$string['run_origin_undo'] = 'Rückgängig';
$string['run_reverseconflict'] = 'Übersprungen: Die Berechtigung wurde seit dem Lauf des ursprünglichen Jobs geändert (jetzt: {$a->current}, vom Original gesetzt: {$a->expected}).';
$string['run_status_aborted'] = 'Vom Precheck abgebrochen';
$string['run_status_failed'] = 'Fehlgeschlagen';
$string['run_status_missed'] = 'Verpasst';
$string['run_status_running'] = 'Läuft';
$string['run_status_success'] = 'Erfolgreich';
$string['run_summary_none'] = 'keine Änderungen';
$string['run_title'] = 'Job „{$a}“ jetzt ausführen';
$string['run_warnings'] = 'Der Precheck hat Warnungen gefunden. Bitte prüfen Sie sie, bevor Sie den Job ausführen.';

$string['setting_autocleanup'] = 'Gelöschte Ziele automatisch bereinigen';
$string['setting_autocleanup_desc'] = 'Wird in Moodle ein Kursbereich oder Kurs gelöscht, wird er sofort aus allen Jobs entfernt. Die Empfänger werden darüber informiert und müssen nichts weiter tun. Ein Job ohne verbleibendes Ziel wird deaktiviert. Ist die Option aus, bleibt das Ziel im Job und wird bei der Ausführung mit Warnung übersprungen; die Empfänger werden informiert, damit sie den Job prüfen können.';
$string['setting_detailrows'] = 'Zeilen in aufgeklappten Details';
$string['setting_detailrows_desc'] = 'Wie viele Zeilen beim Aufklappen von Details angezeigt werden, z. B. die Änderungen eines Laufs im Verlauf. Gibt es mehr, führt ein Link zur Seite mit allen Zeilen.';
$string['setting_failurelimit'] = 'Deaktivieren nach Fehlschlägen';
$string['setting_failurelimit_desc'] = 'Ein Job wird nach dieser Anzahl fehlgeschlagener oder abgebrochener Läufe nach Zeitplan in Folge automatisch deaktiviert, damit er nicht dauerhaft fehlschlägt. Verpasste und manuell gestartete Läufe zählen nicht. 0 = nie deaktivieren.';
$string['setting_heading_cleanup'] = 'Bereinigung';
$string['setting_heading_cleanup_desc'] = 'Was passiert, wenn ein Ziel eines Jobs in Moodle gelöscht wird.';
$string['setting_heading_display'] = 'Anzeige';
$string['setting_heading_display_desc'] = 'Einstellungen für die Seiten des Plugins.';
$string['setting_heading_execution'] = 'Ausführung';
$string['setting_heading_execution_desc'] = 'Einstellungen für die Ausführung der Jobs durch den geplanten Vorgang.';
$string['setting_heading_log'] = 'Protokoll';
$string['setting_heading_log_desc'] = 'Wie lange die Details der Ausführungen aufbewahrt werden.';
$string['setting_heading_notifications'] = 'Mitteilungen';
$string['setting_heading_notifications_desc'] = 'Wer benachrichtigt wird und ob vor einer Ausführung vorgewarnt wird. Jobs können diese Vorgaben überschreiben.';
$string['setting_heading_uninstall'] = 'Deinstallation';
$string['setting_heading_uninstall_desc'] = 'Wird das Plugin deinstalliert, werden seine Jobs, der Verlauf und die Einstellungen gelöscht. Die Berechtigungen, die die Jobs gesetzt haben (Rollen-Overrides in Kursbereichen und Kursen), bleiben unverändert bestehen. Um sie zurückzunehmen, machen Sie die Läufe vor der Deinstallation rückgängig oder führen Sie die Reverse-Jobs aus, oder ändern Sie die Rechte von Hand auf den Seiten „Rechte ändern“ der Kursbereiche und Kurse.';
$string['setting_maxdelay'] = 'Maximale Verzögerung';
$string['setting_maxdelay_desc'] = 'Kann ein geplanter Lauf nicht innerhalb dieser Zeit starten (z. B. weil der Cron nicht lief), wird er als verpasst markiert und nicht ausgeführt. Pro Job überschreibbar.';
$string['setting_maxdelay_jobs'] = 'Die folgenden Jobs können nicht ausgeführt werden, weil ihre maximale Verzögerung kürzer ist als das Intervall des geplanten Vorgangs ({$a}). Bitte prüfen Sie ihre maximale Verzögerung oder die Einstellung oben:';
$string['setting_prewarning'] = 'Vorwarnungen senden';
$string['setting_prewarning_desc'] = 'Vor einem Lauf eine Benachrichtigung mit dem Precheck-Ergebnis senden. Pro Job überschreibbar.';
$string['setting_prewarninglead'] = 'Vorlauf der Vorwarnung';
$string['setting_prewarninglead_desc'] = 'Wie lange vor einem Lauf die Vorwarnung gesendet wird. Fällt der Zeitpunkt auf ein Wochenende oder einen Feiertag, wird sie am Werktag davor gesendet.';
$string['setting_recipients'] = 'Empfänger der Benachrichtigungen';
$string['setting_recipients_desc'] = 'Site-Admins, die Benachrichtigungen zu allen Jobs erhalten. Ist niemand ausgewählt, werden alle Site-Admins benachrichtigt.';
$string['setting_retention'] = 'Änderungsdetails aufbewahren';
$string['setting_retention_desc'] = 'Wie lange die einzelnen Änderungen eines Laufs aufbewahrt werden, gerechnet ab dem Ende des Laufs. Sie werden im Verlauf angezeigt und zum Rückgängigmachen des Laufs benötigt. Ältere Änderungen werden jede Nacht gelöscht; die Läufe bleiben mit der Anzahl ihrer Änderungen im Verlauf, können aber nicht mehr rückgängig gemacht werden. Wird die Frist verkürzt, werden die älteren Änderungen in der nächsten Nacht gelöscht.';
$string['setting_retention_unlimited'] = 'Unbegrenzt';
$string['setting_task'] = 'Die Jobs werden vom geplanten Vorgang „{$a->name}“ ausgeführt, spätestens alle {$a->interval}.';
$string['setting_task_disabled'] = 'Der geplante Vorgang „{$a}“ ist deaktiviert: Es wird kein Job nach Zeitplan ausgeführt.';
$string['setting_task_edit'] = 'Zeitplan des Vorgangs ändern';
$string['settings'] = 'Einstellungen';

$string['target_add'] = 'Ziele hinzufügen';
$string['target_added'] = '{$a} Ziel(e) hinzugefügt.';
$string['target_bulkdeleteconfirm'] = 'Sollen die ausgewählten Ziele und Muster ({$a->count}) wirklich aus diesem Job entfernt werden? Der Job wird dabei deaktiviert.';
$string['target_bulkdeleted'] = 'Aus dem Job entfernt: {$a}';
$string['target_categories'] = 'Kursbereiche';
$string['target_courses'] = 'Kurse';
$string['target_deleteconfirm'] = 'Soll „{$a}“ wirklich aus diesem Job entfernt werden? Der Job wird dabei deaktiviert.';
$string['target_deleted'] = 'Das Ziel wurde entfernt.';
$string['target_inheritance'] = 'In einem Kursbereich gesetzte Berechtigungen werden an alle Unterbereiche und Kurse darin vererbt. Unterbereiche müssen daher nicht einzeln ausgewählt werden.';
$string['target_missing'] = 'Gelöschter Kursbereich bzw. Kurs (Kontext {$a})';
$string['target_none'] = 'Dieser Job hat noch keine Ziele oder Muster.';
$string['target_search'] = 'Suche';
$string['target_search_help'] = 'Suche nach Name, ID-Nummer oder ID. Kursbereiche werden über ihren Namen, ihre ID-Nummer oder ihre ID gefunden, Kurse über den vollständigen Namen, den Kurznamen, die ID-Nummer oder die ID. Es reichen Teile eines Wortes, Groß- und Kleinschreibung spielen keine Rolle. Bereiche oder Kurse, die schon Ziel dieses Jobs sind, werden nicht angeboten.';
$string['target_search_overflow'] = 'Mehr als {$a} Treffer. Bitte verfeinern Sie die Suche.';
$string['target_withselected'] = 'Mit ausgewählten Zielen und Mustern';
$string['targets'] = 'Ziele';
$string['targets_list'] = 'Ziele und Muster des Jobs';
$string['targets_title'] = 'Ziele: {$a}';

$string['task_dailycleanup'] = 'Berechtigungsplaner bereinigen';
$string['task_runjobs'] = 'Zeitgesteuerte Berechtigungsänderungen ausführen';

$string['undo_action'] = 'Rückgängig machen';
$string['undo_blocked'] = 'Der Lauf kann nicht rückgängig gemacht werden: {$a}';
$string['undo_blocked_archived'] = 'Der Job ist archiviert oder existiert nicht mehr.';
$string['undo_blocked_done'] = 'Er wurde bereits rückgängig gemacht.';
$string['undo_blocked_nochanges'] = 'Er hat keine Berechtigungen geändert.';
$string['undo_blocked_purged'] = 'Seine einzelnen Änderungen wurden am Ende der Aufbewahrungsfrist gelöscht.';
$string['undo_blocked_status'] = 'Nur erfolgreiche Läufe können rückgängig gemacht werden.';
$string['undo_blocked_undo'] = 'Ein Rückgängig-Lauf kann nicht rückgängig gemacht werden. Führen Sie stattdessen den Job erneut aus.';
$string['undo_conflict'] = 'Die Berechtigung wurde nach dem Lauf geändert, die spätere Änderung bleibt erhalten.';
$string['undo_done'] = 'Der Lauf des Jobs „{$a->name}“ wurde rückgängig gemacht: {$a->changed} Berechtigung(en) zurückgesetzt, {$a->skipped} übersprungen.';
$string['undo_intro'] = 'Die vom Lauf geänderten Berechtigungen werden auf die Werte von vorher zurückgesetzt. Berechtigungen, die nach dem Lauf geändert wurden, sowie Kursbereiche, Kurse oder Rollen, die nicht mehr existieren, werden übersprungen. Das Rückgängigmachen wird als eigener Lauf protokolliert.';
$string['undo_nothing'] = 'Es kann nichts zurückgesetzt werden: Alle Berechtigungen des Laufs wurden seitdem geändert oder existieren nicht mehr.';
$string['undo_of'] = 'Rückgängig von Lauf vom {$a}';
$string['undo_skipped'] = '{$a} Berechtigung(en) werden übersprungen, siehe Liste unten.';
$string['undo_this'] = 'Diesen Lauf rückgängig machen';
$string['undo_title'] = 'Lauf vom {$a->time} rückgängig machen: {$a->name}';
$string['undo_undone'] = 'Rückgängig gemacht am {$a}';
$string['undo_willreset'] = 'Wird zurückgesetzt';
$string['undo_willskip'] = 'Wird übersprungen';

$string['upcoming'] = 'Anstehende Läufe';
$string['upcoming_days'] = '{$a} Tage';
$string['upcoming_filter_active'] = 'Aktive';
$string['upcoming_filter_all'] = 'Alle';
$string['upcoming_filter_inactive'] = 'Inaktive';
$string['upcoming_holiday'] = 'Feiertag';
$string['upcoming_intro'] = 'Alle Termine der Jobs im gewählten Zeitraum, gemäß ihrem Zeitplan. Archivierte Jobs und Jobs ohne Zeitplan werden nicht aufgeführt. Der Precheck zeigt das Ergebnis zum jetzigen Zeitpunkt; mit der Vorwarnung und vor jedem Lauf wird erneut geprüft. An Wochenenden und berücksichtigten Feiertagen werden keine Vorwarnungen gesendet.';
$string['upcoming_job'] = 'Job';
$string['upcoming_none'] = 'Im gewählten Zeitraum stehen keine Läufe an.';
$string['upcoming_nowarning'] = 'keine';
$string['upcoming_period'] = 'Zeitraum';
$string['upcoming_precheck'] = 'Precheck (jetzt)';
$string['upcoming_precheck_errors'] = 'Fehler: {$a}';
$string['upcoming_precheck_warnings'] = 'Warnungen: {$a}';
$string['upcoming_show'] = 'Jobs';
$string['upcoming_time'] = 'Uhrzeit';
$string['upcoming_warnpast'] = 'vorbei';
$string['upcoming_weekend'] = 'Wochenende';
