-- Funkcje SECURITY DEFINER zmieniajace katalog byly dostepne dla kazdego,
-- kto ma klucz publiczny. Strona i import wolaja je kluczem serwerowym.
-- zapisz_klikniecie zostaje publiczna: uzywa jej /go/ na kluczu publicznym.
revoke execute on function
  public.dopisz_oferty_api(bigint, jsonb, text, text, boolean),
  public.polacz_pozycje(bigint, bigint, text),
  public.scal_partia(text, integer, boolean),
  public.uzupelnij_autora(bigint, text),
  public.zajmij_do_odswiezenia(bigint, integer, integer),
  public.zapisz_sklepy_bb(jsonb),
  public.zarejestruj_numery()
from public, anon, authenticated;

grant execute on function
  public.dopisz_oferty_api(bigint, jsonb, text, text, boolean),
  public.polacz_pozycje(bigint, bigint, text),
  public.scal_partia(text, integer, boolean),
  public.uzupelnij_autora(bigint, text),
  public.zajmij_do_odswiezenia(bigint, integer, integer),
  public.zapisz_sklepy_bb(jsonb),
  public.zarejestruj_numery()
to service_role;
