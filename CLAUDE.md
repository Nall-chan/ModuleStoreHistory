@.claude-rules/symcon-module-rules.md
@STATUS.md

# Diese Library: Module Store History

- Diese Library liest regelmäßig die Downloadzahlen aller Module eines Accounts aus dem Symcon Module Store und schreibt sie in Statusvariablen. Der Verlauf entsteht über das Archiv von Symcon.
- Beschreibung der Schnittstelle: `S:\scripts\store-api\README-Downloadstatistik.md`. Genutzt wird nur der Weg über den MCP-Server des Stores (`publish_my_modules`), nicht Cognito.
- Das MCP-Token hat Schreibrechte auf den Store: Das Modul ruft ausschließlich `publish_my_modules` auf, das Token erscheint nie in Debug, Log, Variablen oder Tests.
