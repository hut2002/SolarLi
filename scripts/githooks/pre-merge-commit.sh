#!/bin/sh
# pre-merge-commit — deleguje do pre-commit. NIE duplikuj logiki tutaj.
# Kopia bajt w bajt rodzi ten sam rozjazd, ktory opisuje naglowek pre-commit.
#
# TEN PLIK NIE DZIALA URUCHOMIONY ZE ZRODLA. `dirname -- "$0"` wskazuje wtedy
# scripts/githooks/, gdzie sasiad nazywa sie pre-commit.SH — proba konczy sie
# kodem 127. Poprawnie dziala WYLACZNIE kopia zainstalowana w katalogu hookow,
# gdzie sasiad nazywa sie pre-commit. Testuj kopie zainstalowana, nie zrodlo.
#
# NIE "naprawiaj" tego, wskazujac tutaj pre-commit.sh — zepsuloby to kopie
# zainstalowana, czyli jedyna, ktora Git faktycznie uruchamia.
#
# Instalacja i weryfikacja: scripts/githooks/install_hooks.sh
exec "$(dirname -- "$0")/pre-commit"
