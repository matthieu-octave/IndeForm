import fs from 'node:fs/promises';
import path from 'node:path';
import { FileBlob, SpreadsheetFile, Workbook } from '@oai/artifact-tool';

const [mode, file, ...args] = process.argv.slice(2);
const durationFormat = '[h]" h "mm" min "ss" s"';
const secondsPerDay = 86400;
const maximumRow = 2008;
const historicalMode = 'Reconstitué';

function dateSerial(timestamp) {
  const [day] = new Intl.DateTimeFormat('fr-CA', { timeZone: 'Europe/Paris' })
    .format(new Date(timestamp)).split(' ');
  return Date.parse(day + 'T00:00:00Z') / 86400000 + 25569;
}

function elapsed(start, end, activity) {
  const points = [start, ...activity.filter(point => point > start && point < end), end];
  return Math.round(points.slice(1).reduce((total, point, index) => {
    const gap = point - points[index];
    return total + (gap <= 300000 ? gap : 0);
  }, 0) / 1000);
}

function entry(id, timestamp, category, title, detail, seconds, countMode, status, proof, notes, origin = 'Codex') {
  return [id, dateSerial(timestamp), origin,
    title, detail, category, seconds === null ? null : seconds / secondsPerDay, null,
    status, countMode, proof, notes];
}

function applyRow(sheet, index) {
  sheet.getRange('B' + index).setNumberFormat('dd/mm/yyyy');
  sheet.getRange('G' + index + ':H' + index).setNumberFormat(durationFormat);
  sheet.getRange('H' + index).formulas = [['=IF(G' + index + '="","",SUM(G$9:G' + index + '))']];
}

function setHeader(range, fill = '#16392F') {
  range.format.fill = fill;
  range.format.font.color = '#FFFFFF';
  range.format.font.bold = true;
}

async function initialize() {
  const [historyPath, transcriptPath, preview, currentStarted] = args;
  const sources = await Promise.all([fs.readFile(historyPath, 'utf8'), fs.readFile(transcriptPath, 'utf8')]);
  const activity = sources[1].trim().split(/\r?\n/).map(line => {
    try {
      const event = JSON.parse(line);
      return ['response_item', 'event_msg'].includes(event.type) ? Date.parse(event.timestamp) : NaN;
    } catch {
      return NaN;
    }
  }).filter(Number.isFinite).sort((a, b) => a - b);
  const rows = sources[0].trim().split(/\r?\n/).map((line, index) => {
    const [day, start, end, category, title, detail] = line.split('|');
    const first = Date.parse('2026-' + day + 'T' + start + 'Z');
    const last = Date.parse('2026-' + day + 'T' + end + 'Z');
    return entry(index + 1, first, category, title, detail, elapsed(first, last, activity),
      historicalMode, 'Effectué', 'Fil Codex · ' + day.slice(3) + '/' + day.slice(0, 2), '');
  });
  const historicalSeconds = Math.round(rows.reduce((sum, row) => sum + row[6], 0) * secondsPerDay);
  const workbook = Workbook.create();
  const sheet = workbook.worksheets.add('Journal');
  const references = workbook.worksheets.add('Références');
  sheet.showGridLines = false;
  references.showGridLines = false;
  sheet.getRange('A1:L1').merge();
  sheet.getRange('A1').values = [['FORM’PILOT  /  JOURNAL DES TÂCHES']];
  setHeader(sheet.getRange('A1:L1'));
  sheet.getRange('A1:L1').format.font.size = 19;
  sheet.getRange('A1:L1').format.rowHeight = 36;
  sheet.getRange('A2:L2').merge();
  sheet.getRange('A2').values = [['INDÉ’FORM  /  SUIVI DU TEMPS DE PROJET']];
  sheet.getRange('A2:L2').format.fill = '#E9F2ED';
  sheet.getRange('A2:L2').format.font.color = '#215847';
  sheet.getRange('A2:L2').format.rowHeight = 24;
  sheet.getRange('A4:H4').values = [['Temps cumulé', null, 'Historique reconstitué', 'Temps suivi', 'Temps déclaré', null, 'Taux (€/h)', 'Valeur indicative']];
  sheet.getRange('A4:H4').format.font.bold = true;
  sheet.getRange('A5').formulas = [['=SUM(G9:G2008)']];
  sheet.getRange('C5:E5').formulas = [[
    '=SUMIF(J9:J2008,"Reconstitué",G9:G2008)',
    '=SUMIF(J9:J2008,"Chronométré",G9:G2008)',
    '=SUMIF(J9:J2008,"Déclaré",G9:G2008)',
  ]];
  sheet.getRange('H5').formulas = [['=IF(G5="","",A5*24*G5)']];
  sheet.getRange('A5:E5').setNumberFormat(durationFormat);
  sheet.getRange('A5:H5').format.rowHeight = 28;
  sheet.getRange('A5:H5').format.fill = '#E9F2ED';
  sheet.getRange('A5:H5').format.font.bold = true;
  sheet.getRange('A5:H5').format.horizontalAlignment = 'left';
  sheet.getRange('G5').format.fill = '#FFF0D8';
  sheet.getRange('G5').format.font.color = '#1D4ED8';
  sheet.getRange('G5').setNumberFormat('0.00" €"');
  sheet.getRange('H5').setNumberFormat('#,##0.00" €"');
  sheet.getRange('A7:L7').merge();
  sheet.getRange('A7').values = [['Saisissez votre taux en G5. Les règles de comptage et les sources sont détaillées dans l’onglet Références.']];
  sheet.getRange('A7:L7').format.font.color = '#3D5F52';
  sheet.getRange('A8:L8').values = [['ID','Date / période','Origine','Fonctionnalité','Détail de la tâche','Catégorie','Durée','Durée (cumul)','État','Mode de comptage','Preuve / source','Notes']];
  [18, 15, 23, 42, 58, 16, 18, 21, 16, 23, 30, 36].forEach((width, index) => {
    sheet.getRange(String.fromCharCode(65 + index) + ':' + String.fromCharCode(65 + index)).format.columnWidth = width;
  });
  sheet.getRange('A8:L8').format.rowHeight = 24;
  sheet.getRange('A9:L' + maximumRow).format.rowHeight = 33;
  sheet.getRange('B9:B' + maximumRow).format.horizontalAlignment = 'center';
  sheet.getRange('G9:H' + maximumRow).format.horizontalAlignment = 'center';
  sheet.getRange('D9:E' + maximumRow).format.wrapText = true;
  sheet.getRange('K9:L' + maximumRow).format.wrapText = true;
  sheet.freezePanes.freezeRows(8);
  references.getRange('A1:B1').merge();
  references.getRange('A1').values = [['RÉFÉRENCES ET RÈGLES DE COMPTAGE']];
  setHeader(references.getRange('A1:B1'));
  references.getRange('A1:B1').format.rowHeight = 32;
  references.getRange('A3:B11').values = [
    ['Élément', 'Méthode'],
    ['Périmètre', 'Travaux Form’Pilot et Indé’Form visibles dans le fil de projet, du 27 octobre au 28 novembre 2026, puis suivi au fil des tâches.'],
    ['Source historique', 'Horodatages des messages et opérations du fil Codex. Le dossier Laravel et les décisions du fil servent à identifier les travaux.'],
    ['Reconstitué', 'Temps écoulé entre les traces d’activité d’une même tâche. Les intervalles de plus de cinq minutes entre traces sont exclus. Cette règle peut exclure du travail sans trace et compter de courtes attentes.'],
    ['Chronométré', 'Temps écoulé entre le début et la fin du travail pris en charge dans Codex, déduction faite des pauses et attentes identifiées.'],
    ['Déclaré', 'Temps renseigné à la main pour ajouter du travail réalisé hors du fil. Il entre dans le cumul.'],
    ['Durée inconnue', 'Laisser la durée vide si elle est inconnue. Le cumul ne change pas.'],
    ['Valeur indicative', 'Temps cumulé converti en heures décimales et multiplié par le taux horaire saisi. Ce calcul donne un repère de coût pour le projet.'],
    ['Date', 'Chaque ligne reprend la date du début de la tâche, dans le fuseau Europe/Paris.'],
  ];
  setHeader(references.getRange('A3:B3'));
  references.getRange('A:A').format.columnWidth = 29;
  references.getRange('B:B').format.columnWidth = 102;
  references.getRange('A4:A11').format.font.bold = true;
  references.getRange('A4:B11').format.rowHeight = 39;
  references.getRange('A4:B11').format.wrapText = true;
  const started = Date.parse(currentStarted);
  const trackedSeconds = Math.max(1, Math.round((Date.now() - started) / 1000));
  rows.push(entry(rows.length + 1, started, 'Pilotage', 'Créer le journal et son suivi',
    'Reconstituer l’historique des tâches et vérifier le mécanisme d’ajout au classeur.', trackedSeconds,
    'Chronométré', 'Effectué', 'Classeur de suivi · fil Codex', 'Inclut la préparation de l’historique et du classeur.'));
  const lastRow = rows.length + 8;
  sheet.getRange('A9:L' + lastRow).values = rows;
  const table = sheet.tables.add('A8:L' + lastRow, true, 'TachesFormPilot');
  table.style = 'TableStyleMedium4';
  setHeader(sheet.getRange('A8:L8'));
  for (let row = 9; row <= lastRow; row++) applyRow(sheet, row);
  const total = Number(sheet.getRange('A5').values[0][0]);
  if (Math.abs(total * secondsPerDay - historicalSeconds - trackedSeconds) > 0.5) {
    throw new Error('Le cumul du journal ne correspond pas aux durées.');
  }
  const rate = sheet.getRange('G5');
  rate.values = [[100]];
  if (Math.abs(Number(sheet.getRange('H5').values[0][0]) - total * 2400) > 0.0001) {
    throw new Error('Le taux horaire ne produit pas la valorisation attendue.');
  }
  rate.values = [[null]];
  await save(workbook);
  if (preview !== '-') {
    await fs.mkdir(preview, { recursive: true });
    for (const [sheetName, range, name] of [['Journal', 'A1:L14', 'journal.png'], ['Références', 'A1:B11', 'references.png']]) {
      const blob = await workbook.render({ sheetName, range, scale: 1 });
      await fs.writeFile(path.join(preview, name), new Uint8Array(await blob.arrayBuffer()));
    }
  }
  console.log(JSON.stringify({ count: rows.length, historicalSeconds, trackedSeconds }));
}

async function append() {
  const [startValue, category, title, detail, excluded = '0', status = 'Effectué',
    proof = 'Fil Codex', override, countMode = 'Chronométré',
    origin = ['Déclaré', 'Estimé', 'À renseigner'].includes(countMode) ? 'Utilisateur' : 'Codex'] = args;
  const started = Date.parse(startValue);
  const seconds = override === undefined ? Math.max(1, Math.round((Date.now() - started) / 1000 - Number(excluded))) :
    override === 'inconnue' ? null : Number(override);
  if (!Number.isFinite(started) || !category?.trim() || !title?.trim() || !detail?.trim() ||
      (seconds !== null && (!Number.isFinite(seconds) || seconds < 0)) ||
      !['Chronométré', 'Déclaré', 'Estimé', 'À renseigner'].includes(countMode) ||
      (countMode === 'À renseigner' && seconds !== null)) {
    throw new Error('Date ISO, catégorie, titre, détail ou durée invalide.');
  }
  const workbook = await SpreadsheetFile.importXlsx(await FileBlob.load(file));
  const sheet = workbook.worksheets.getItem('Journal');
  const table = sheet.tables.getItem('TachesFormPilot');
  const prior = sheet.getRange('A9:L' + (8 + table.getDataRows().length)).values;
  const index = prior.length + 9;
  if (index > maximumRow) throw new Error('Étendre les plages de cumul avant de dépasser 2 000 entrées.');
  const id = Math.max(0, ...prior.map(row => Number(row[0]) || 0)) + 1;
  const expectedSeconds = prior.reduce((sum, row) => sum + (Number(row[6]) || 0) * secondsPerDay, seconds ?? 0);
  table.rows.add(null, [entry(id, started, category, title, detail, seconds, countMode, status, proof, '', origin)]);
  applyRow(sheet, index);
  if (Math.abs(Number(sheet.getRange('A5').values[0][0]) * secondsPerDay - expectedSeconds) > 0.5) {
    throw new Error('Le cumul ne correspond pas à l’ajout.');
  }
  await save(workbook);
  console.log(JSON.stringify({ id, index, seconds, totalSeconds: Math.round(expectedSeconds) }));
}

async function audit() {
  const [historyPath, tracePath, userTimePath, relatedTracePath, startedAt, preview] = args;
  const workbook = await SpreadsheetFile.importXlsx(await FileBlob.load(file));
  const sheet = workbook.worksheets.getItem('Journal');
  const references = workbook.worksheets.getItem('Références');
  const table = sheet.tables.getItem('TachesFormPilot');
  const existingRows = table.getDataRows().length;
  if (sheet.getRange('E4').values[0][0] === 'Votre temps estimé') {
    throw new Error('Le contrôle historique figure déjà dans le journal.');
  }
  const [history, traceText, personal, relatedText] = await Promise.all(
    [historyPath, tracePath, userTimePath, relatedTracePath].map(source => fs.readFile(source, 'utf8')),
  );
  const readTrace = input => input.trim().split(/\r?\n/).flatMap(line => {
    try { return [JSON.parse(line)]; } catch { return []; }
  });
  const trace = readTrace(traceText);
  const relatedTrace = readTrace(relatedText);
  const activity = trace.filter(event => ['response_item', 'event_msg'].includes(event.type))
    .map(event => Date.parse(event.timestamp)).filter(Number.isFinite).sort((a, b) => a - b);
  const existing = sheet.getRange('A9:L' + (existingRows + 8)).values;
  let nextId = Math.max(...existing.map(row => Number(row[0]) || 0)) + 1;
  const oldTracked = Math.round(Number(existing[48][6]) * secondsPerDay);
  const waitForAnswers = [['14:56:34.907', '15:04:29.280'], ['15:05:05.126', '15:23:23.325'],
    ['15:23:54.472', '15:44:10.692']];
  const adjustments = new Map([
    [3, [['11:14:25.357', '11:14:38.572']]],
    [12, waitForAnswers],
    [45, [['17:14:52.238', '17:16:01.877']]],
  ]);
  let oldHistorical = 0;
  let correctedHistorical = 0;
  for (const [index, line] of history.trim().split(/\r?\n/).entries()) {
    const [day, first, last, , title] = line.split('|');
    const time = stamp => Date.parse('2026-' + day + 'T' + stamp + 'Z');
    const start = time(first);
    const end = time(last);
    if (existing[index][3] !== title) throw new Error('Ligne historique inattendue : ' + title);
    const previous = elapsed(start, end, activity);
    if (previous !== Math.round(Number(existing[index][6]) * secondsPerDay)) {
      throw new Error('Écart lors du rapprochement avec le classeur : ' + title);
    }
    const stops = adjustments.get(index + 1);
    let current = previous;
    if (stops) {
      let cursor = start;
      current = 0;
      for (const [pause, resume] of stops) {
        current += elapsed(cursor, time(pause), activity);
        cursor = time(resume);
      }
      current += elapsed(cursor, end, activity);
      sheet.getRange('G' + (index + 9)).values = [[current / secondsPerDay]];
      sheet.getRange('L' + (index + 9)).values = [['Ancien relevé : ' + previous + ' s. Intervalle entre actions ou attente de réponse écarté.']];
    }
    oldHistorical += previous;
    correctedHistorical += current;
  }
  const originalRun = trace.find(event => event.payload?.type === 'task_started' && event.timestamp.startsWith('2026-11-29T06:26:31'));
  const originalEnd = trace.find(event => event.payload?.type === 'task_complete' && event.timestamp.startsWith('2026-11-29T06:36:06'));
  const originalMeasured = Math.round((Date.parse(originalEnd.timestamp) - Date.parse(originalRun.timestamp)) / 1000);
  sheet.getRange('G57').values = [[originalMeasured / secondsPerDay]];
  sheet.getRange('L57').values = [['Trace complète du tour Codex. Le relevé initial s’arrêtait à l’enregistrement du classeur.']];
  let relatedStart;
  let relatedSeconds = 0;
  for (const event of relatedTrace) {
    if (event.payload?.type === 'task_started') relatedStart = Date.parse(event.timestamp);
    if (event.payload?.type === 'task_complete' && relatedStart !== undefined) {
      relatedSeconds += (Date.parse(event.timestamp) - relatedStart) / 1000;
      relatedStart = undefined;
    }
  }
  relatedSeconds = Math.round(relatedSeconds);
  const newRows = [entry(nextId++, '2026-11-27T17:10:10Z', 'Cadrage',
    'Définir les modules Indé’Form', 'Préciser le rôle de chaque module et proposer le périmètre de Form’Studio.',
    relatedSeconds, historicalMode, 'Effectué', 'Fil Codex Indé’Form · 27/11', 'Cadrage de la gamme. Inclut cinq réponses Codex.')];
  let personalSeconds = 0;
  for (const line of personal.trim().split(/\r?\n/)) {
    const [day, minutes, category, title, detail, evidence] = line.split('|');
    const seconds = minutes === '' ? null : Number(minutes) * 60;
    personalSeconds += seconds ?? 0;
    newRows.push(entry(nextId++, day + 'T12:00:00Z', category, title, detail, seconds,
      seconds === null ? 'À renseigner' : 'Estimé', seconds === null ? 'À confirmer' : 'Observé dans le fil',
      evidence, seconds === null ? 'Renseigner si applicable.' : 'Durée indicative, modifiable.', 'Utilisateur'));
  }
  const newTracked = Math.round((Date.now() - Date.parse(startedAt)) / 1000);
  newRows.push(entry(nextId, startedAt, 'Pilotage', 'Revérifier le temps et intégrer les interventions',
    'Recalculer les durées, vérifier les attentes et ajouter le temps personnel identifiable.',
    newTracked, 'Chronométré', 'Effectué', 'Fil Codex · 29/11', 'Suivi décompté séparément du développement.'));
  table.rows.add(null, newRows);
  const lastRow = existingRows + newRows.length + 8;
  for (let index = existingRows + 9; index <= lastRow; index++) applyRow(sheet, index);
  sheet.getRange('C4:E4').values = [['Codex reconstitué', 'Codex chronométré', 'Votre temps estimé']];
  sheet.getRange('E5').formulas = [['=SUMIFS(G9:G2008,C9:C2008,"Utilisateur",J9:J2008,"Estimé")']];
  sheet.getRange('I4').values = [['Temps déclaré']];
  sheet.getRange('I5').formulas = [['=SUMIF(J9:J2008,"Déclaré",G9:G2008)']];
  sheet.getRange('I5').setNumberFormat(durationFormat);
  sheet.getRange('I4:I5').format.font.bold = true;
  sheet.getRange('I5').format.fill = '#E9F2ED';
  sheet.getRange('I5').format.horizontalAlignment = 'left';
  sheet.getRange('I:I').format.columnWidth = 25;
  sheet.getRange('K:K').format.columnWidth = 39;
  sheet.getRange('A7').values = [['Saisissez votre taux en G5. Les durées estimées sont modifiables en colonne G. Voir Références pour les règles de comptage.']];
  references.getRange('A4:B13').values = [
    ['Périmètre', 'Form’Pilot et cadrage Indé’Form visibles dans les échanges du 27 octobre au 29 novembre 2026.'],
    ['Codex reconstitué', 'Temps entre les traces historiques du fil. Les intervalles silencieux de plus de cinq minutes et les périodes identifiées d’attente de réponse sont écartés.'],
    ['Codex chronométré', 'Temps du début à la fin du travail pris en charge dans Codex. Comprend la création et la révision du journal.'],
    ['Votre temps estimé', 'Valeurs indicatives pour la rédaction des consignes, la lecture, les arbitrages, les tests et les manipulations signalées. Pour les réponses rapprochées, le délai observé sert de repère.'],
    ['Durées entre messages', 'Une fenêtre entre messages peut inclure une pause ou d’autres activités. Les estimations n’en prennent qu’une partie. Les versions intermédiaires d’une même consigne sont regroupées.'],
    ['Temps déclaré', 'Saisir la durée en G et choisir Déclaré en J. Après confirmation d’une estimation, mettre à jour la même ligne pour éviter de compter ce temps deux fois. Format de saisie : 0:15:00 pour 15 min.'],
    ['Durée à renseigner', 'Une durée inconnue reste vide. Les réglages Google ou autres travaux réalisés côté utilisateur peuvent être renseignés quand leur durée est connue.'],
    ['Valeur indicative', 'Le temps cumulé, y compris le suivi du projet et le temps estimé, est multiplié par le taux en G5. La valeur évolue quand une durée est corrigée.'],
    ['Date', 'Date du travail ou de l’échange, dans le fuseau Europe/Paris. La colonne Preuve / source précise les regroupements.'],
    ['Révision du 29/11', 'L’ancien cumul se composait de 2 h 29 min 29 s de traces Codex et de 9 min 09 s de préparation du journal. La révision vérifie ces chiffres ligne par ligne et complète le périmètre.'],
  ];
  references.getRange('A4:B13').format.rowHeight = 46;
  references.getRange('A4:B13').format.wrapText = true;
  references.getRange('A4:A13').format.font.bold = true;
  const earlierExtras = existing.slice(49).reduce((sum, row) => sum + (Number(row[6]) || 0) * secondsPerDay, 0);
  const expected = correctedHistorical + originalMeasured + relatedSeconds + personalSeconds + newTracked + earlierExtras;
  if (Math.abs(Number(sheet.getRange('A5').values[0][0]) * secondsPerDay - expected) > 0.5 ||
      Math.abs(Number(sheet.getRange('E5').values[0][0]) * secondsPerDay - personalSeconds) > 0.5) {
    throw new Error('Écart dans la réconciliation des totaux.');
  }
  const previews = [['Journal', 'A1:L12', 'journal.png'], ['Références', 'A1:B13', 'references.png'],
    ['Journal', 'C' + (existingRows + 10) + ':L' + (existingRows + 15), 'ajouts.png']];
  if (preview !== '-') {
    await fs.mkdir(preview, { recursive: true });
    for (const [sheetName, range, name] of previews) {
      const blob = await workbook.render({ sheetName, range, scale: 1 });
      await fs.writeFile(path.join(preview, name), new Uint8Array(await blob.arrayBuffer()));
    }
  }
  await save(workbook);
  console.log(JSON.stringify({ oldHistorical, oldTracked, correctedHistorical, originalMeasured,
    relatedSeconds, personalSeconds, newTracked, earlierExtras, total: expected, count: existingRows + newRows.length }));
}

async function save(workbook) {
  await fs.mkdir(path.dirname(file), { recursive: true });
  const temp = file + '.' + process.pid + '.tmp.xlsx';
  try {
    const exported = await SpreadsheetFile.exportXlsx(workbook);
    await exported.save(temp);
    await fs.rename(temp, file);
  } finally {
    await fs.rm(temp, { force: true });
    await fs.rm(temp + '.inspect.ndjson', { force: true });
  }
}

if (!file || !['initialiser', 'ajouter', 'verifier'].includes(mode)) {
  throw new Error('Utilisation : journal-projet.mjs initialiser|ajouter|verifier fichier.xlsx arguments');
}
await { initialiser: initialize, ajouter: append, verifier: audit }[mode]();
