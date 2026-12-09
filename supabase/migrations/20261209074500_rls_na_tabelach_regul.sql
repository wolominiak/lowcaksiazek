/*
 * RLS na trzech tabelach reguł.
 *
 * Zakladajac je napisalem samo "create table" i nie dodalem
 * "enable row level security". Supabase domyslnie daje rolom anon
 * i authenticated pelne prawa do tabel w public, a klucz publiczny
 * jest w kodzie strony - wiec kazdy mogl tu pisac. Supabase zglosil
 * to mailem jako "Tabela dostepna publicznie".
 *
 * Grozny byl zapis, nie odczyt: te tabele nie trzymaja zadnych
 * danych osobowych ani cen. Ale wstawienie "kryminal" do
 * gatunki_nieksiazkowe kazaloby najblizszemu importowi oznaczyc
 * wszystkie kryminaly jako towar i wyciac je z serwisu, a wpis do
 * cofnij_towar z powodem 'trzy_braki_import' zrobilby to samo
 * z dowolna lista id.
 *
 * Odbieram uprawnienia I wlaczam RLS. Samo RLS by wystarczylo, ale
 * dwie zapory zamiast jednej kosztuja tu zero.
 *
 * Nic sie nie psuje:
 * - strona nie czyta tych tabel wprost (sprawdzone w kodzie),
 * - import laczy sie kluczem serwerowym, ktory RLS omija,
 * - scal_gatunki_partia jest SECURITY DEFINER, wiec czyta reguly
 *   i pisze do cofnij_towar prawami wlasciciela, nie wolajacego.
 *
 * Celowo NIE dodaje zadnej polityki. Brak polityki przy wlaczonym
 * RLS znaczy "nikt poza wlascicielem i service_role", i dokladnie
 * o to chodzi. Supabase pokazuje to potem jako uwage poziomu INFO
 * "RLS enabled, no policy" - to jest stan docelowy, nie usterka.
 */
revoke all on public.cofnij_towar         from anon, authenticated;
revoke all on public.gatunki_nieksiazkowe from anon, authenticated;
revoke all on public.gatunki_scalenia     from anon, authenticated;

alter table public.cofnij_towar         enable row level security;
alter table public.gatunki_nieksiazkowe enable row level security;
alter table public.gatunki_scalenia     enable row level security;
