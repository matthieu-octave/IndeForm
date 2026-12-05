# Suivi des tâches de Form’Pilot

Pour chaque nouvelle tâche de projet prise en charge dans Codex, consigner une ligne dans le classeur avant la réponse finale, y compris si la tâche est partielle ou bloquée. Utiliser un résultat cohérent par ligne. Pour une demande comportant plusieurs travaux autonomes, les chronométrer et les consigner séparément, sans recouvrement.

- Relever l’heure de début dès la prise en charge et l’heure de fin après les vérifications. Déduire les pauses et attentes identifiées.
- Journaliser aussi le temps de l’utilisateur lorsqu’une tâche demande des consignes, des réponses, des arbitrages, des tests ou des manipulations. Ajouter une ligne d’origine Utilisateur pour un ensemble cohérent. Prioriser la durée Déclaré donnée par l’utilisateur. Si des traces permettent une estimation raisonnable, utiliser Estimé et indiquer le repère utilisé en Preuve / source. Le délai entre deux messages sert de repère et peut inclure des pauses. Si l’intervention est connue et sa durée impossible à estimer, utiliser À renseigner et laisser la durée vide. Lorsqu’une durée estimée est ensuite confirmée, corriger la ligne existante.
- Charger les dépendances de l’espace de travail Codex pour obtenir les chemins du Node fourni et de ses modules. Depuis la racine du projet (variable `$racineProjet`, par exemple `H:\Indé'Form` sur le poste de Matthieu), exécuter la commande ci-dessous en une seule fois après les vérifications de la tâche. Le dernier argument facultatif permet de passer directement un nombre de secondes mesuré, puis un mode facultatif de comptage.
- Résumer le livrable dans le titre et le détail. Garder les mots de passe, jetons, et informations de compte hors du classeur. Contrôler le résultat de la commande. Si le classeur est verrouillé, signaler la ligne à reporter avec son titre et sa durée, afin de l’ajouter à la prochaine ouverture disponible. Éviter les ajouts en parallèle.
- Le classeur est local au projet. Lors du travail dans une copie du dépôt ou un autre dossier, utiliser son emplacement d’origine (`$racineProjet`).

~~~powershell
$racineProjet = "H:\Indé'Form"   # à adapter au poste
$journalPath = Join-Path $racineProjet "journal\Journal des tâches - Form’Pilot - vérifié.xlsx"
$journalArgs = @($journalPath, $heureDebutIso, $categorie, $titre, $detail, $secondesDePause, 'Effectué', 'Fil Codex')
& (Join-Path $racineProjet "journal\outils\journal-projet.ps1") -NodeExecutable $nodeExecutable -NodeModules $nodeModules -Mode ajouter -JournalArguments $journalArgs

$journalArgs = @($journalPath, $heureDebutIso, $categorie, $titre, $detail, '0', 'Observé dans le fil', $repere, $dureeEnSecondes, 'Estimé')
& (Join-Path $racineProjet "journal\outils\journal-projet.ps1") -NodeExecutable $nodeExecutable -NodeModules $nodeModules -Mode ajouter -JournalArguments $journalArgs
~~~

Dans la commande de suivi utilisateur, utiliser 'Déclaré' lorsque la durée a été donnée. Pour une durée inconnue, passer 'inconnue' et 'À renseigner' comme deux derniers arguments.
