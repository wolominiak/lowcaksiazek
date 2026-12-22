-- Dopisek "wyd. 2027" trzeba zdjac PRZED podzialem tytulu po ". ".
-- W odwrotnej kolejnosci zostawalo "Era supernowej wyd" i ta sama ksiazka
-- stala na liscie dwa razy, a wznowienia z dopiskiem nie byly rozpoznawane.
do $m$
declare
  stara text := pg_get_functiondef('public.odswiez_nowosci()'::regprocedure);
  z  text := $a$btrim(public.normalizuj(regexp_replace(
             split_part(split_part(split_part(c.tytul, '. ', 1), ' (', 1), ' [', 1),
             '(?i)\s*(wyd\.?|wydanie|w\.)\s*[0-9]+.*$', ''))) as t$a$;
  na text := $a$btrim(public.normalizuj(split_part(split_part(split_part(
             regexp_replace(c.tytul, '(?i)[\s\[(]+(wyd\.?|wydanie|w\.)\s*[0-9]+.*$', ''),
             '. ', 1), ' (', 1), ' [', 1))) as t$a$;
begin
  if position(z in stara) = 0 then
    raise exception 'odswiez_nowosci ma inna tresc, niz zaklada ta migracja';
  end if;
  execute replace(stara, z, na);
end $m$;

select public.odswiez_nowosci();
