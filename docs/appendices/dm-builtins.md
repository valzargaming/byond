# Appendix: DM built-in names, keywords, and operators (516.1692)

Extracted from the compiler built-in name tables/strings in `byondcore.dll`.
Names are grouped by role for readability; the full contiguous binary string
table includes some legacy/case-variant aliases (`findText`, `cmpText`,
`sortText`) and internal helpers (`_dm_*`, `_dms_*`) that are not ordinary DM
call targets.

## Special variables, macros, and compile-time symbols

```text
world  usr  src  args  caller  callee  .return_type  .arg
__FILE__  __LINE__  __MAIN__  __TYPE__  __PROC__  __IMPLIED_TYPE__
DM_VERSION  DM_BUILD  DEBUG  SHOW_CODE  FILE_DIR
$loc  define  defined  PASSWORD_TRIGGER
var  proc  verb  set  new  del  return  break  continue  goto
waitfor  static  global  tmp  const  final  hidden  background
instant  popup_menu  pointer  macro  alias  config
```

## Statements and control flow

```text
if  else  while  for  .for_k,v  switch  .switch_cases  case
try  catch  throw
```

## Operators and compiler syntax tokens

```text
=  +=  -=  *=  /=  %=  |=  &=  ^=  <<=  >>=  &&=  ||=  %%=
==  !=  <>  <  >  <=  >=  <=>  ?  :  ?.  ?.(lhs)  ?:(lhs)
+  -  *  /  %  **  &  |  ^  ~  <<  >>  !  &&  ||  in  to
. (chain)  : (chain)  .call  .reference  .dereference  .index
.post++  .post--  .asslist
```

## Internal runtime helpers (not ordinary public calls)

```text
_dm_new_icon  _dm_turn_icon  _dm_flip_icon  _dm_shift_icon
_dm_icon_intensity  _dm_icon_blend  _dm_icon_swap_color
_dm_icon_draw_box  _dm_icon_insert  _dm_icon_map_colors
_dm_icon_scale  _dm_icon_crop  _dm_icon_getpixel  _dm_icon_size
_dm_db_new_con  _dm_db_connect  _dm_db_new_query  _dm_db_execute
_dm_db_next_row  _dm_db_error_msg  _dm_db_close  _dm_db_is_connected
_dm_db_quote  _dm_db_rows_affected  _dm_db_row_count  _dm_db_columns
_dm_database
_dms_new_kernel  _dms_parse  _dms_export_text  _dms_prepare
eval  load_resource  call  call_ext  load_ext
```

## Type, path, and identity

```text
ispath  istype  astype  typesof  hascall  initial  nameof
text2path  refcount  locate  null
isnull  isnum  istext  isicon  isfile  islist  ismob  isobj
ismovable  isturf  isarea  isloc  issaved  ispointer  ispixloc  isvector
```

## Math and numeric

```text
abs  sqrt  sin  cos  tan  arcsin  arccos  arctan
round  floor  ceil  trunc  fract  sign  isnan  isinf
min  max  clamp  lerp  prob  rand  rand_seed  roll  pick  noise_hash
rgb  rgb2num
values_sum  values_product  values_dot  values_cut_under  values_cut_over
```

## Text, encoding, and files

```text
length  length_char  lentext  lentext_char
copytext  copytext_char  text2ascii  text2ascii_char  ascii2text
findtext  findtext_char  findText  findtextEx  findtextEx_char
replacetext  replacetext_char  replacetextEx  replacetextEx_char
findlasttext  findlasttext_char  findlasttextEx  findlasttextEx_char
spantext  spantext_char  nonspantext  nonspantext_char
splittext  splittext_char  jointext  splicetext  splicetext_char
trimtext  cmptext  cmpText  cmptextEx  sorttext  sortText  sorttextEx
addtext  lowertext  uppertext  text2num  num2text
ckey  cKey  ckeyEx
html_encode  html_decode  url_encode  url_decode
json_encode  json_decode  md5  sha1  time2text
text2file  file2text  fcopy  fcopy_rsc  fexists  fdel  flist  ftime
filedata  shell
```

## Lists and parameters

```text
list  alist  newlist  arglist  list2params  params2list
association  .asslist
```

## Spatial/view and movement

```text
view  oview  viewers  oviewers  hearers  ohearers  range  orange  block
get_dist  get_dir  turn  locate
step  step_to  step_away  step_towards  step_rand
walk  walk_to  walk_away  walk_towards  walk_rand
get_step  get_step_to  get_step_away  get_step_towards  get_step_rand
get_steps_to  bounds_dist  bound_pixloc  obounds
```

## Icons, sound, animation, filters, and render objects

```text
icon  icon_states  flick  animate
filter  particles  generator  make_generator
mutable_appearance  image  sound  matrix  vector  pixloc
missile
```

## Input, output, UI, and runtime control

```text
alert  input  output  win  winset  winget  winclone  winshow  winexists
stat  sleep  spawn  shutdown  CRASH  startup
```

## Client/server/hub and world hooks

```text
world/World  (built-in procs and vars per `/world` reference: New, Del,
Tick, Topic, Export, Import, Repack/Repop, Reboot, OpenPort, Profile,
GetConfig, SetConfig, IsBanned, GetScores/SetScores, GetMedal/SetMedal/
ClearMedal, GetCredits/AddCredits/PayCredits, IsSubscribed)
client  mob  obj  turf  area  datum
```

## Built-in special functions / legacy names

```text
regex  association  expanding  pointer
```

---

## Runtime/compiler limits and defaults observed

| Limit/default | Value / behavior | Evidence |
|---|---:|---|
| `world.view` default | `5` → 11×11 tiles; allowed `-1..34` or `"WxH"`; max ~5000 tiles (~70×70) | shipped ref |
| `world.icon_size` default | `32` (or `"WxH"`) | shipped ref + `0xc8` default 32 |
| `world.fps` default | 10 (`10 / tick_lag`); tick resolution 1 ms | shipped ref |
| `world.tick_lag` default | 1 (1/10 s) | shipped ref |
| `world.ticks`/loop protection | `world.loop_checks=1`; infinite loop warning/background conversion | binary strings |
| DM version/build | `DM_VERSION=516`, `DM_BUILD=1692` | prelude/header |
| DMB world version | `516`; min compatibility `514 <468/500/...>` | observed compiler output |
| Savefile DMB/world version compatibility | savefile `byond_version`/`byond_build` default 0; worlds pre-515 default version 514; checks on header/version/build | strings/help |
| Max macro arguments | `%hu` limit; compiler errors `exceeded maximum number of macro arguments (%hu)` / `too many macro arguments` | binary strings |
| Max map symbols | `Maximum number of map symbols exceeded.` | binary string |
| Max rsc entries | `Maximum number of rsc entries exceeded.` | binary string |
| Max stats/stat panels | `Maximum number of stats exceeded (%hu)`, `Maximum number of stat panels exceeded (%hu)` | binary strings (uint16 indices) |
| Max particle count | default 100 (`particles/count`), user-settable | prelude |
| Max wave/ripple stack per pass | 10 | shipped ref |
| Sound channels | explicit `1..1024`, `0` auto; priority `0..255` | shipped ref/binary |
| Output `max-lines` | default skin `1000`, `0` = no limit | `byond.dmf`/skin ref |
| View max | ~5000 tiles (~70×70) | shipped ref |
| Network file page | `0x7fe00` = 524,288 bytes | binary constants/doc 05 |
| Client/server max compressed message | `0x100000` (1 MiB) / `0x1000000` (16 MiB) checks | doc 05/strings |
| World/Del timeout | 30 seconds for sleeping operations | shipped ref |
| World time accuracy warning | reboot within 19 days of running time | shipped CHM manual |
| BYONDAPI API version | 516.1674 | `byondapi.h` |
| BYONDAPI reference `NONE` | `0xffff` | `byondapi.h` |
| DMI versions | v4.0 current; v3 conversion supported | binary/help |
| `world.maxx/maxy/maxz` default | 0; map coords 1..max; if any compile-time dimension set, others default 1 | shipped ref |
| `client.control_freak` | default 0; flags ALL=1, SKIN=2, MACROS=4 | prelude |
| `world.Profile` default | START=0, REFRESH=0, RESTART=2, STOP=1, CLEAR=2, AVERAGE=4 | prelude |
| `world.movement_mode` default | `LEGACY_MOVEMENT_MODE=0` | prelude/help |
| `world.map_format` default | `TOPDOWN_MAP=0` (pre-455 compatibility uses `TILED_ICON_MAP`) | prelude/help |
| `sound` volume default | 100; pan 0; frequency 0; falloff 1; environment -1 | prelude/help |
| `particles` defaults | width/height 100; spawning 1; count 100; bound -1000..1000 | prelude |
| `dm_filter` vars | x, y, size, offset, color, alpha, flags, repeat, falloff, radius, space, icon, render_source | prelude |
| Default RGB/HSL/HSV/HCY constants | see `dm-constants.md` | prelude |
| Default `mapwindow.map` icon-size | 0 = stretch-to-fit | `byond.dmf` |
| Default output max lines | 1000; default output style `.system {color:#ff0000;}` | `byond.dmf` |
| Default skin dimensions | mainwindow 640×440, input 517×20, etc. | `default-skin.md` |
