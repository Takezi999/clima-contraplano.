<?php
/**
 * Clima ContraPlano
 *
 * Bloque de clima para contraplano.cl: muestra la temperatura de 16 ciudades de Chile,
 * el pronóstico de las próximas 12 horas y un fondo que cambia según el clima (día, noche,
 * lluvia, etc.). Los datos vienen de la API Open-Meteo y se guardan 30 minutos en caché.
 *
 * Instalación en WordPress (plugin Code Snippets):
 *   1. Fragmentos de código > Añadir fragmento > tipo PHP > "Ejecutar en todas partes".
 *   2. Pegar este archivo SIN la línea "<?php" y presionar "Guardar y activar".
 *   3. LiteSpeed Cache > Purgar todo.
 */
function cp_clima_localidades() {
    return array(
        'Arica'        => array( -18.4783, -70.3126 ),
        'Iquique'      => array( -20.2133, -70.1503 ),
        'Antofagasta'  => array( -23.6509, -70.3975 ),
        'Copiapó'      => array( -27.3668, -70.3323 ),
        'La Serena'    => array( -29.9027, -71.2519 ),
        'Valparaíso'   => array( -33.0472, -71.6127 ),
        'Santiago'     => array( -33.4489, -70.6693 ),
        'Rancagua'     => array( -34.1708, -70.7444 ),
        'Talca'        => array( -35.4264, -71.6554 ),
        'Chillán'      => array( -36.6066, -72.1034 ),
        'Concepción'   => array( -36.8201, -73.0444 ),
        'Temuco'       => array( -38.7359, -72.5904 ),
        'Valdivia'     => array( -39.8142, -73.2459 ),
        'Puerto Montt' => array( -41.4693, -72.9424 ),
        'Coyhaique'    => array( -45.5712, -72.0685 ),
        'Punta Arenas' => array( -53.1638, -70.9171 ),
    );
}

// Ícono según el código del clima; de noche usa luna.
function cp_clima_icono( $c, $dia = 1 ) {
    if ( $c <= 1 )  return $dia ? '☀️' : '🌙';
    if ( $c === 2 ) return $dia ? '⛅' : '☁️';
    if ( $c === 3 ) return '☁️';
    if ( $c <= 48 ) return '🌫️';
    if ( $c <= 57 ) return '🌦️';
    if ( $c <= 67 ) return '🌧️';
    if ( $c <= 77 ) return '❄️';
    if ( $c <= 82 ) return '🌧️';
    if ( $c <= 86 ) return '❄️';
    return '⛈️';
}

// Tema de color del panel según el clima.
function cp_clima_tema( $c ) {
    if ( $c <= 1 )  return 'sol';
    if ( $c === 2 ) return 'parcial';
    if ( $c === 3 ) return 'nublado';
    if ( $c <= 48 ) return 'niebla';
    if ( $c <= 67 ) return 'lluvia';
    if ( $c <= 77 ) return 'nieve';
    if ( $c <= 82 ) return 'lluvia';
    if ( $c <= 86 ) return 'nieve';
    return 'tormenta';
}

function cp_clima_datos() {
    $cache = get_transient( 'cp_clima_v3' );
    if ( $cache !== false ) {
        return $cache;
    }
    $locs = cp_clima_localidades();
    $lats = array();
    $lons = array();
    foreach ( $locs as $c ) {
        $lats[] = $c[0];
        $lons[] = $c[1];
    }
    $url = 'https://api.open-meteo.com/v1/forecast?latitude=' . implode( ',', $lats )
         . '&longitude=' . implode( ',', $lons )
         . '&current=temperature_2m,weather_code,is_day'
         . '&hourly=temperature_2m,precipitation_probability,weather_code,is_day'
         . '&forecast_hours=12&timezone=America%2FSantiago';

    $resp = wp_remote_get( $url, array( 'timeout' => 8 ) );
    if ( is_wp_error( $resp ) ) {
        set_transient( 'cp_clima_v3', array(), 5 * MINUTE_IN_SECONDS );
        return array();
    }
    $json = json_decode( wp_remote_retrieve_body( $resp ), true );
    if ( ! is_array( $json ) ) {
        set_transient( 'cp_clima_v3', array(), 5 * MINUTE_IN_SECONDS );
        return array();
    }
    if ( isset( $json['current'] ) ) {
        $json = array( $json );
    }
    $out = array();
    $i   = 0;
    foreach ( array_keys( $locs ) as $nombre ) {
        if ( isset( $json[ $i ]['current']['temperature_2m'] ) ) {
            $cod = (int) $json[ $i ]['current']['weather_code'];
            $dia = isset( $json[ $i ]['current']['is_day'] ) ? (int) $json[ $i ]['current']['is_day'] : 1;
            $horas = array();
            if ( isset( $json[ $i ]['hourly']['time'] ) ) {
                foreach ( $json[ $i ]['hourly']['time'] as $k => $t ) {
                    $hd = isset( $json[ $i ]['hourly']['is_day'][ $k ] ) ? (int) $json[ $i ]['hourly']['is_day'][ $k ] : 1;
                    $horas[] = array(
                        'h' => substr( $t, 11, 5 ),
                        't' => round( $json[ $i ]['hourly']['temperature_2m'][ $k ] ),
                        'i' => cp_clima_icono( (int) $json[ $i ]['hourly']['weather_code'][ $k ], $hd ),
                        'p' => (int) $json[ $i ]['hourly']['precipitation_probability'][ $k ],
                    );
                }
            }
            $out[] = array(
                'nombre' => $nombre,
                'temp'   => round( $json[ $i ]['current']['temperature_2m'] ),
                'icono'  => cp_clima_icono( $cod, $dia ),
                'tema'   => cp_clima_tema( $cod ),
                'dia'    => $dia,
                'horas'  => $horas,
            );
        }
        $i++;
    }
    set_transient( 'cp_clima_v3', $out, 30 * MINUTE_IN_SECONDS );
    return $out;
}

function cp_clima_flotante() {
    if ( is_admin() ) {
        return;
    }
    $datos = cp_clima_datos();
    if ( empty( $datos ) ) {
        return;
    }

    $principal = 'Valparaíso'; // ciudad por defecto
    $p = $datos[0];
    foreach ( $datos as $d ) {
        if ( $d['nombre'] === $principal ) {
            $p = $d;
            break;
        }
    }
    $clase = 'cp-t-' . $p['tema'] . ( empty( $p['dia'] ) ? ' cp-noche' : '' );

    $css = '#cp-clima,#cp-m-panel{--a:11,26,43;--b:18,40,66;--c:28,60,98;--deco:linear-gradient(transparent,transparent)}
#cp-clima{position:fixed !important;bottom:20px !important;right:12px !important;left:auto !important;top:auto !important;z-index:2147483646 !important;font-family:Arial,sans-serif !important}
#cp-clima.cp-en-menu{display:none !important}
#cp-clima .cp-c-boton{display:flex !important;align-items:center;gap:8px;background:linear-gradient(135deg,rgba(var(--a),.88),rgba(var(--b),.8)) !important;color:#fff !important;border:1px solid rgba(255,255,255,.28) !important;border-radius:14px !important;padding:8px 12px !important;min-height:44px;cursor:pointer !important;-webkit-backdrop-filter:blur(14px) saturate(160%);backdrop-filter:blur(14px) saturate(160%);box-shadow:0 8px 24px rgba(0,0,0,.35),inset 0 1px 0 rgba(255,255,255,.35);transition:transform .2s ease,box-shadow .2s ease,filter .2s ease}
#cp-clima .cp-c-boton:hover{transform:translateY(-2px);box-shadow:0 12px 30px rgba(0,0,0,.45),inset 0 1px 0 rgba(255,255,255,.4);filter:brightness(1.12)}
#cp-clima .cp-c-boton:active{transform:scale(.97)}
#cp-clima .cp-c-ico{font-size:20px;line-height:1}
#cp-clima .cp-c-temp{font-weight:800;font-size:16px;color:#fff}
.cp-m-ltemp{font-size:.62em;font-weight:400;opacity:.85;margin-left:.35em;vertical-align:middle}
#cp-m-panel{position:fixed;top:0;right:12px;z-index:2147483646;width:400px;max-width:calc(100vw - 24px);max-height:80vh;overflow-y:auto;scrollbar-width:thin;scrollbar-color:rgba(255,255,255,.35) transparent;box-sizing:border-box;padding:16px;background:var(--deco),linear-gradient(165deg,rgba(var(--a),.84),rgba(var(--b),.76) 55%,rgba(var(--c),.7));-webkit-backdrop-filter:blur(22px) saturate(180%);backdrop-filter:blur(22px) saturate(180%);border:1px solid rgba(255,255,255,.3);border-radius:18px;box-shadow:0 18px 50px rgba(0,0,0,.45),inset 0 1px 0 rgba(255,255,255,.45),inset 0 -1px 0 rgba(255,255,255,.08);color:#fff;text-align:left;text-shadow:0 1px 2px rgba(0,0,0,.22);opacity:0;visibility:hidden;pointer-events:none;transform:translateY(-10px) scale(.97);transform-origin:top right;transition:opacity .22s ease,transform .26s cubic-bezier(.2,.8,.2,1),visibility 0s linear .26s}
#cp-m-panel.cp-abierto{opacity:1;visibility:visible;pointer-events:auto;transform:none;transition:opacity .22s ease,transform .26s cubic-bezier(.2,.8,.2,1),visibility 0s}
#cp-clima #cp-m-panel{position:absolute;top:auto;right:0;bottom:calc(100% + 10px);transform-origin:bottom right;transform:translateY(10px) scale(.97)}
#cp-clima #cp-m-panel.cp-abierto{transform:none}
#cp-m-panel,#cp-m-panel *{box-sizing:border-box;font-family:Arial,sans-serif !important;text-transform:none !important;letter-spacing:normal !important;font-style:normal;text-decoration:none}
#cp-m-panel{font-size:13px !important;line-height:1.3 !important;font-weight:400 !important}
#cp-m-panel .cp-m-xw{position:sticky;top:0;height:0;display:flex;justify-content:flex-end;z-index:3}
#cp-m-panel .cp-m-x{display:flex !important;align-items:center;justify-content:center;width:28px !important;height:28px !important;min-height:0 !important;min-width:0 !important;margin:-6px -6px 0 0 !important;padding:0 !important;background:rgba(255,255,255,.18) !important;color:#fff !important;border:1px solid rgba(255,255,255,.34) !important;border-radius:50% !important;font-size:17px !important;line-height:1 !important;cursor:pointer;box-shadow:none !important;transition:background .18s ease,transform .25s ease}
#cp-m-panel .cp-m-x:hover{background:rgba(255,255,255,.34) !important;transform:rotate(90deg)}
#cp-m-panel .cp-m-top{display:flex;align-items:center;gap:12px;padding-bottom:12px;padding-right:36px;border-bottom:1px solid rgba(255,255,255,.22)}
#cp-m-panel .cp-m-ico{font-size:34px !important;line-height:1;display:inline-block}
#cp-m-panel .cp-m-who{flex:1;display:flex;flex-direction:column;gap:3px}
#cp-m-panel .cp-m-who small{font-size:10px !important;letter-spacing:1px !important;color:rgba(255,255,255,.78);font-weight:700 !important}
#cp-m-panel .cp-m-nom{font-size:20px !important;font-weight:800 !important;color:#fff;display:inline-block}
#cp-m-panel .cp-m-tmp{font-size:38px !important;font-weight:800 !important;color:#fff;line-height:1;display:inline-block}
#cp-m-panel .cp-m-sub{margin:14px 0 8px;font-size:11px !important;font-weight:700 !important;color:rgba(255,255,255,.78);letter-spacing:.8px !important;text-transform:uppercase !important}
#cp-m-panel .cp-m-hrs{position:relative}
#cp-m-panel .cp-m-hs{display:none;gap:6px;overflow-x:auto;padding-bottom:4px}
#cp-m-panel .cp-m-hs.cp-m-on{display:flex}
#cp-m-panel .cp-m-h{flex:0 0 auto;min-width:52px;display:flex;flex-direction:column;align-items:center;gap:3px;background:rgba(255,255,255,.13);border:1px solid rgba(255,255,255,.22);border-radius:12px;padding:6px 4px;text-align:center;box-shadow:inset 0 1px 0 rgba(255,255,255,.22)}
#cp-m-panel .cp-m-h b{font-size:11px !important;color:rgba(255,255,255,.8);font-weight:700 !important}
#cp-m-panel .cp-m-h span{font-size:16px !important;line-height:1}
#cp-m-panel .cp-m-h i{font-size:13px !important;font-weight:800 !important;color:#fff}
#cp-m-panel .cp-m-h em{font-size:11px !important;font-weight:700 !important;color:#d6ecff}
#cp-m-panel .cp-m-ar{display:none !important}
#cp-m-panel .cp-m-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:6px}
#cp-m-panel .cp-m-chip{display:flex !important;justify-content:space-between;align-items:center;gap:4px;width:100%;height:auto;min-height:0;padding:8px 9px !important;margin:0 !important;background:rgba(255,255,255,.13) !important;color:#fff !important;border:1px solid rgba(255,255,255,.22) !important;border-radius:10px !important;box-shadow:inset 0 1px 0 rgba(255,255,255,.2) !important;cursor:pointer;font-size:12px !important;line-height:1.2 !important;transition:background .18s ease,transform .18s ease,border-color .18s ease}
#cp-m-panel .cp-m-chip:hover{background:rgba(255,255,255,.26) !important;transform:translateY(-2px)}
#cp-m-panel .cp-m-chip:active{transform:scale(.97)}
#cp-m-panel .cp-m-chip.cp-m-sel{background:rgba(255,255,255,.34) !important;border-color:rgba(255,255,255,.65) !important}
#cp-m-panel .cp-m-cn{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-align:left}
#cp-m-panel .cp-m-ct{font-weight:800 !important;white-space:nowrap}
#cp-m-panel .cp-m-cred{margin:12px 0 0;font-size:10px !important;color:rgba(255,255,255,.7)}
#cp-m-panel .cp-m-cred a{display:inline !important;padding:0 !important;border:0 !important;background:none !important;color:#fff !important;font-size:10px !important;text-decoration:underline !important}
#cp-m-panel .cp-m-cred a::before,#cp-m-panel .cp-m-cred a::after{display:none !important;content:none !important}
#cp-m-panel.cp-t-sol{--deco:radial-gradient(circle at 12% -4%,rgba(255,238,170,.65),transparent 46%)}
#cp-m-panel.cp-t-parcial{--deco:radial-gradient(circle at 12% -4%,rgba(255,238,190,.38),transparent 44%)}
#cp-m-panel.cp-t-lluvia,#cp-m-panel.cp-t-tormenta{--deco:repeating-linear-gradient(100deg,rgba(255,255,255,.07) 0 1px,transparent 1px 9px)}
#cp-m-panel.cp-t-nieve{--deco:radial-gradient(2px 2px at 14% 18%,rgba(255,255,255,.9),transparent),radial-gradient(2.4px 2.4px at 34% 8%,rgba(255,255,255,.8),transparent),radial-gradient(2px 2px at 58% 22%,rgba(255,255,255,.85),transparent),radial-gradient(2.4px 2.4px at 78% 12%,rgba(255,255,255,.8),transparent),radial-gradient(2px 2px at 90% 30%,rgba(255,255,255,.7),transparent),radial-gradient(2px 2px at 24% 38%,rgba(255,255,255,.7),transparent)}
#cp-m-panel.cp-noche.cp-t-sol,#cp-m-panel.cp-noche.cp-t-parcial{--deco:radial-gradient(circle at 88% -2%,rgba(214,226,255,.42),transparent 34%),radial-gradient(1.3px 1.3px at 12% 18%,rgba(255,255,255,.95),transparent),radial-gradient(1px 1px at 28% 8%,rgba(255,255,255,.8),transparent),radial-gradient(1.4px 1.4px at 46% 22%,rgba(255,255,255,.9),transparent),radial-gradient(1px 1px at 63% 10%,rgba(255,255,255,.75),transparent),radial-gradient(1.2px 1.2px at 80% 24%,rgba(255,255,255,.9),transparent),radial-gradient(1px 1px at 38% 40%,rgba(255,255,255,.6),transparent),radial-gradient(1.2px 1.2px at 72% 38%,rgba(255,255,255,.7),transparent)}
@keyframes cpIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}
@keyframes cpFloat{0%,100%{transform:translateY(0)}50%{transform:translateY(-3px)}}
@keyframes cpPop{0%{transform:scale(.8);opacity:.3}60%{transform:scale(1.12)}100%{transform:scale(1);opacity:1}}
@keyframes cpTema{0%{filter:brightness(1.4) saturate(1.3)}100%{filter:none}}
@keyframes cpNudge{0%,100%{transform:translateX(0)}50%{transform:translateX(3px)}}
#cp-m-panel.cp-abierto .cp-m-top{animation:cpIn .35s ease backwards}
#cp-m-panel.cp-abierto .cp-m-ico{animation:cpFloat 3s ease-in-out .4s infinite}
#cp-m-panel.cp-abierto .cp-m-chip{animation:cpIn .34s ease backwards;animation-delay:calc(var(--i) * 22ms + 120ms)}
#cp-m-panel .cp-m-hs.cp-m-on .cp-m-h{animation:cpIn .3s ease backwards;animation-delay:calc(var(--i) * 28ms)}
#cp-m-panel .cp-pop{animation:cpPop .4s ease !important}
#cp-m-panel.cp-tema-cambia{animation:cpTema .55s ease}
@media(hover:hover) and (pointer:fine){
#cp-m-panel .cp-m-hs{scrollbar-width:none}
#cp-m-panel .cp-m-hs::-webkit-scrollbar{display:none}
#cp-m-panel .cp-m-ar{display:flex !important;position:absolute;top:0;bottom:4px;width:36px;align-items:center;justify-content:center;margin:0 !important;padding:0 !important;border:0 !important;border-radius:0 !important;box-shadow:none !important;color:#fff !important;font-size:26px !important;line-height:1 !important;cursor:pointer;z-index:2;opacity:0;pointer-events:none;transition:opacity .25s ease}
#cp-m-panel .cp-m-ar-l{left:0;background:linear-gradient(90deg,rgba(var(--a),.9),rgba(var(--a),0)) !important;justify-content:flex-start;padding-left:4px !important}
#cp-m-panel .cp-m-ar-r{right:0;background:linear-gradient(270deg,rgba(var(--a),.9),rgba(var(--a),0)) !important;justify-content:flex-end;padding-right:4px !important}
#cp-m-panel .cp-m-ar.cp-on{opacity:1;pointer-events:auto}
#cp-m-panel .cp-m-ar.cp-on:hover span{animation:cpNudge .9s ease-in-out infinite}
}
#cp-m-panel.cp-hoja{top:auto !important;bottom:12px !important;left:12px !important;right:12px !important;width:auto !important;max-width:520px !important;margin:0 auto !important;max-height:72vh;transform-origin:bottom center;transform:translateY(28px) scale(.98)}
#cp-m-panel.cp-hoja.cp-abierto{transform:none}
@media(max-width:767px){
#cp-clima{bottom:83px !important}
}
@media(max-width:560px){
#cp-m-panel .cp-m-grid{grid-template-columns:repeat(2,1fr)}
#cp-m-panel{padding:12px}
}
@media(prefers-reduced-motion:reduce){
#cp-m-panel,#cp-m-panel *,#cp-clima .cp-c-boton{animation:none !important;transition:none !important}
}';

    // Colores del fondo según el clima (día y noche): tres tonos RGB por tema.
    $temas = array(
        'sol'      => array( '38,102,196', '66,148,230', '118,190,250' ),
        'parcial'  => array( '52,100,160', '88,140,190', '140,175,210' ),
        'nublado'  => array( '70,84,102', '100,113,129', '134,146,160' ),
        'niebla'   => array( '84,94,108', '112,122,134', '148,156,166' ),
        'lluvia'   => array( '42,54,70', '64,78,96', '94,108,126' ),
        'tormenta' => array( '28,32,50', '48,54,76', '72,78,104' ),
        'nieve'    => array( '96,118,144', '128,150,174', '164,182,202' ),
    );
    $noches = array(
        'sol'      => array( '6,12,34', '14,28,68', '28,46,98' ),
        'parcial'  => array( '10,16,36', '24,36,64', '42,56,88' ),
        'nublado'  => array( '14,20,30', '28,38,52', '46,58,76' ),
        'niebla'   => array( '18,24,34', '34,44,58', '54,64,80' ),
        'lluvia'   => array( '8,13,22', '22,32,46', '38,52,70' ),
        'tormenta' => array( '8,10,20', '22,26,44', '40,46,72' ),
        'nieve'    => array( '22,32,48', '40,56,80', '66,84,114' ),
    );
    foreach ( $temas as $k => $v ) {
        $css .= "\n#cp-clima.cp-t-" . $k . ',#cp-m-panel.cp-t-' . $k . '{--a:' . $v[0] . ';--b:' . $v[1] . ';--c:' . $v[2] . '}';
    }
    foreach ( $noches as $k => $v ) {
        $css .= "\n#cp-clima.cp-noche.cp-t-" . $k . ',#cp-m-panel.cp-noche.cp-t-' . $k . '{--a:' . $v[0] . ';--b:' . $v[1] . ';--c:' . $v[2] . '}';
    }

    $js = '(function(){var root=document.getElementById("cp-clima"),panel=document.getElementById("cp-m-panel");if(!root||!panel)return;
document.body.appendChild(root);
var btn=root.querySelector(".cp-c-boton");
var mq=window.matchMedia("(min-width:1101px)");
var chips=panel.querySelectorAll(".cp-m-chip"),sets=panel.querySelectorAll(".cp-m-hs");
var tIco=panel.querySelector(".cp-m-ico"),tNom=panel.querySelector(".cp-m-nom"),tTmp=panel.querySelector(".cp-m-tmp");
var bIco=btn.querySelector(".cp-c-ico"),bTmp=btn.querySelector(".cp-c-temp");
var modoTxt=0,ico="",tempTxt="",anchor=null;
function norm(s){return (s||"").toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g,"").replace(/\s+/g," ").trim();}
function vis(el){return !!el&&el.getClientRects().length>0;}
function limpiar(c){return (c||"").replace(/\b(current[-_a-z]*|menu-item-has-children|lang-item[-a-z0-9]*|menu-item-language[-a-z]*)\b/g,"").replace(/\s+/g," ").trim();}
function pop(el){el.classList.remove("cp-pop");void el.offsetWidth;el.classList.add("cp-pop");}
function items(){return Array.prototype.slice.call(document.querySelectorAll(".cp-m-item"));}
function visibles(){return items().filter(vis);}
function txt(){return modoTxt===0?"El Clima":(modoTxt===1?"Clima":ico);}
function pintar(){
var t=txt();
items().forEach(function(it){
var l=it.querySelector(".cp-m-lab"),g=it.querySelector(".cp-m-ltemp");
if(l&&l.textContent!==t){l.textContent=t;}
if(g&&g.textContent!==tempTxt){g.textContent=tempTxt;}
});
}
var arL=panel.querySelector(".cp-m-ar-l"),arR=panel.querySelector(".cp-m-ar-r"),dirAr=0,raf=0,last=0;
function scroller(){return panel.querySelector(".cp-m-hs.cp-m-on");}
function flechas(){
var s=scroller();if(!s||!arL||!arR)return;
var max=s.scrollWidth-s.clientWidth;
arL.classList.toggle("cp-on",s.scrollLeft>4);
arR.classList.toggle("cp-on",max>4&&s.scrollLeft<max-4);
}
function paso(ts){
var s=scroller();
if(!dirAr||!s){raf=0;last=0;return;}
var max=s.scrollWidth-s.clientWidth;
if((dirAr<0&&s.scrollLeft<=0)||(dirAr>0&&s.scrollLeft>=max)){dirAr=0;raf=0;last=0;flechas();return;}
if(!last){last=ts;}
var dt=Math.min(ts-last,50);last=ts;
s.scrollLeft+=dirAr*dt*0.12;
flechas();
raf=requestAnimationFrame(paso);
}
function mover(d){dirAr=d;last=0;if(!raf){raf=requestAnimationFrame(paso);}}
function parar(){dirAr=0;}
function tema(ch){
[root,panel].forEach(function(el){
Array.prototype.slice.call(el.classList).forEach(function(c){if(c.indexOf("cp-t-")===0||c==="cp-noche"){el.classList.remove(c);}});
el.classList.add("cp-t-"+ch.dataset.tema);
if(ch.dataset.noche==="1"){el.classList.add("cp-noche");}
});
}
function elegir(ch,anim){
ico=ch.dataset.ico;tempTxt=ch.dataset.temp+"°";
tIco.textContent=ch.dataset.ico;tNom.textContent=ch.dataset.nombre;tTmp.textContent=tempTxt;
bIco.textContent=ch.dataset.ico;bTmp.textContent=tempTxt;
pintar();
chips.forEach(function(x){x.classList.toggle("cp-m-sel",x===ch);});
sets.forEach(function(x){x.classList.toggle("cp-m-on",x.dataset.nombre===ch.dataset.nombre);});
tema(ch);flechas();
if(anim){pop(tIco);pop(tNom);pop(tTmp);panel.classList.remove("cp-tema-cambia");void panel.offsetWidth;panel.classList.add("cp-tema-cambia");setTimeout(function(){panel.classList.remove("cp-tema-cambia");},600);}
try{localStorage.setItem("cp_clima_ciudad",ch.dataset.nombre);}catch(err){}
}
function vertical(h,li){
var hs=getComputedStyle(h),ls=getComputedStyle(li);
if(hs.display.indexOf("flex")>-1){return hs.flexDirection.indexOf("column")>-1;}
if(hs.display.indexOf("grid")>-1){return true;}
return (ls.display==="block"||ls.display==="list-item")&&ls.float==="none";
}
function montar(){
var as=document.querySelectorAll("a"),hosts=[],i;
for(i=0;i<as.length;i++){
if(norm(as[i].textContent)!=="tendencias"||as[i].closest(".cp-m-item"))continue;
var l0=as[i].closest("li");
if(!l0||!l0.parentNode)continue;
if(hosts.indexOf(l0.parentNode)<0){hosts.push(l0.parentNode);}
}
hosts.forEach(function(h){
if(h.querySelector(".cp-m-item"))return;
var lis=Array.prototype.filter.call(h.children,function(x){return x.tagName==="LI";});
function buscar(t){
for(var k=0;k<lis.length;k++){var a=lis[k].querySelector("a");if(a&&norm(a.textContent)===t){return k;}}
return -1;
}
var clave="lo ultimo",k=buscar(clave);
if(k<0){clave="revista";k=buscar(clave);}
if(k<0){clave="tendencias";k=buscar(clave);}
if(k<0)return;
var refLi=lis[k],tpl=k>0?lis[k-1]:refLi,tplA=tpl.querySelector("a");
var li=document.createElement("li");
li.className=limpiar((tpl.className||"")+" cp-m-item");
li.style.position="relative";li.style.whiteSpace="nowrap";
var a=document.createElement("a");
a.href="#";
a.className=limpiar((tplA?tplA.className:"")+" cp-m-link");
var lab=document.createElement("span");lab.className="cp-m-lab";
var tp=document.createElement("span");tp.className="cp-m-ltemp";
a.appendChild(lab);a.appendChild(tp);li.appendChild(a);
var antes=(clave==="lo ultimo")&&vertical(h,refLi);
h.insertBefore(li,antes?refLi:refLi.nextSibling);
});
pintar();
return items().length>0;
}
function langVisible(){
var c=document.querySelectorAll("li.lang-item,li.menu-item-language,li[class*=wpml-ls-item],li[class*=trp-language]");
for(var i=0;i<c.length;i++){if(vis(c[i]))return c[i];}
return null;
}
function estilo(it,m){
var im="important",lk=it.querySelector(".cp-m-link");
if(m===0){
it.style.removeProperty("margin-left");it.style.removeProperty("margin-right");
if(lk){lk.style.removeProperty("padding-left");lk.style.removeProperty("padding-right");}
}else{
it.style.setProperty("margin-left","0",im);it.style.setProperty("margin-right","0",im);
if(lk){lk.style.setProperty("padding-left","14px",im);lk.style.setProperty("padding-right","14px",im);}
}
}
function envuelto(it){
var t=it.getBoundingClientRect().top,b=it.previousElementSibling;
if(b&&Math.abs(b.getBoundingClientRect().top-t)>8)return true;
var lg=langVisible();
if(lg&&Math.abs(lg.getBoundingClientRect().top-t)>8)return true;
return false;
}
function ajustar(it){
for(var m=0;m<3;m++){modoTxt=m;estilo(it,m);pintar();if(!envuelto(it))return true;}
return false;
}
function colocar(){
if(!mq.matches||!panel.classList.contains("cp-abierto")||panel.classList.contains("cp-hoja")||panel.parentNode!==document.body)return;
var a=(anchor&&vis(anchor))?anchor:null;
if(!a){var v=visibles()[0];a=v?v.querySelector(".cp-m-link"):null;}
if(!a)return;
var r=a.getBoundingClientRect(),w=panel.offsetWidth;
var right=Math.min(Math.max(12,window.innerWidth-r.right),window.innerWidth-w-12);
panel.style.top=(r.bottom+14)+"px";
panel.style.right=Math.max(12,right)+"px";
}
function flotante(){
root.classList.remove("cp-en-menu");
items().forEach(function(it){it.style.display="none";});
panel.classList.remove("cp-hoja");
if(panel.parentNode!==root){root.appendChild(panel);panel.classList.remove("cp-abierto");panel.style.top="";panel.style.right="";}
}
function enMenu(hoja){
root.classList.add("cp-en-menu");
panel.classList.toggle("cp-hoja",hoja);
if(panel.parentNode!==document.body){document.body.appendChild(panel);panel.classList.remove("cp-abierto");}
if(hoja){panel.style.top="";panel.style.right="";}
}
function modo(){
items().forEach(function(it){it.style.display="";});
if(!montar()){flotante();return;}
if(mq.matches){
var v=visibles();
if(!v.length){flotante();return;}
if(ajustar(v[0])){enMenu(false);}else{flotante();}
}else{
modoTxt=0;pintar();
items().forEach(function(it){estilo(it,0);});
enMenu(true);
}
}
chips.forEach(function(ch){ch.addEventListener("click",function(){elegir(ch,true);});});
var guardada=null;try{guardada=localStorage.getItem("cp_clima_ciudad");}catch(err){}
var ini=null;
chips.forEach(function(ch){if(guardada&&ch.dataset.nombre===guardada){ini=ch;}});
if(!ini){ini=panel.querySelector(".cp-m-chip.cp-m-sel")||chips[0];}
if(ini){elegir(ini,false);}
document.addEventListener("click",function(e){
var t=e.target,l=t.closest?t.closest(".cp-m-link"):null;
if(l){e.preventDefault();e.stopPropagation();anchor=l;panel.classList.toggle("cp-abierto");colocar();flechas();return;}
if(btn.contains(t)){e.preventDefault();e.stopPropagation();panel.classList.toggle("cp-abierto");flechas();return;}
if(t.closest&&t.closest(".cp-m-x")){e.preventDefault();panel.classList.remove("cp-abierto");return;}
if(!panel.contains(t)){panel.classList.remove("cp-abierto");setTimeout(modo,400);}
},true);
document.addEventListener("keydown",function(e){if(e.key==="Escape"){panel.classList.remove("cp-abierto");}});
window.addEventListener("scroll",colocar,{passive:true});
sets.forEach(function(x){x.addEventListener("scroll",flechas,{passive:true});});
if(arL&&arR){
arL.addEventListener("mouseenter",function(){mover(-1);});
arR.addEventListener("mouseenter",function(){mover(1);});
arL.addEventListener("mouseleave",parar);
arR.addEventListener("mouseleave",parar);
arL.addEventListener("click",function(){var x=scroller();if(!x)return;if(x.scrollBy){x.scrollBy({left:-160,behavior:"smooth"});}else{x.scrollLeft-=160;}});
arR.addEventListener("click",function(){var x=scroller();if(!x)return;if(x.scrollBy){x.scrollBy({left:160,behavior:"smooth"});}else{x.scrollLeft+=160;}});
}
var tr=null,to=null;
window.addEventListener("resize",function(){clearTimeout(tr);tr=setTimeout(function(){modo();flechas();},150);});
modo();
window.addEventListener("load",modo);
if(document.fonts&&document.fonts.ready){document.fonts.ready.then(modo);}
if(mq.addEventListener){mq.addEventListener("change",modo);}else{mq.addListener(modo);}
if(window.MutationObserver){
var ob=new MutationObserver(function(ms){
var ok=ms.some(function(m){var n=m.target.nodeType===1?m.target:m.target.parentElement;return n&&!n.closest(".cp-m-item,#cp-m-panel,#cp-clima");});
if(ok){clearTimeout(to);to=setTimeout(modo,300);}
});
ob.observe(document.body,{childList:true,subtree:true});
setTimeout(function(){ob.disconnect();},8000);
}
})();';

    echo '<style>' . $css . '</style>';
    echo '<div id="cp-clima" class="' . esc_attr( $clase ) . '">';
    echo '<button type="button" class="cp-c-boton" aria-label="Ver el clima"><span class="cp-c-ico">' . $p['icono'] . '</span><span class="cp-c-temp">' . intval( $p['temp'] ) . '°</span></button>';
    echo '<div id="cp-m-panel" class="' . esc_attr( $clase ) . '" role="dialog" aria-label="El clima">';
    echo '<div class="cp-m-xw"><button type="button" class="cp-m-x" aria-label="Cerrar el clima">&times;</button></div>';
    echo '<div class="cp-m-top"><span class="cp-m-ico">' . $p['icono'] . '</span><div class="cp-m-who"><small>EL CLIMA AHORA</small><strong class="cp-m-nom">' . esc_html( $p['nombre'] ) . '</strong></div><span class="cp-m-tmp">' . intval( $p['temp'] ) . '°</span></div>';

    echo '<div class="cp-m-sub">Próximas 12 horas</div><div class="cp-m-hrs">';
    echo '<button type="button" class="cp-m-ar cp-m-ar-l" aria-label="Horas anteriores"><span>&#8249;</span></button>';
    echo '<button type="button" class="cp-m-ar cp-m-ar-r" aria-label="Horas siguientes"><span>&#8250;</span></button>';
    foreach ( $datos as $d ) {
        echo '<div class="cp-m-hs' . ( $d['nombre'] === $p['nombre'] ? ' cp-m-on' : '' ) . '" data-nombre="' . esc_attr( $d['nombre'] ) . '">';
        $n = 0;
        foreach ( $d['horas'] as $h ) {
            echo '<div class="cp-m-h" style="--i:' . $n . '"><b>' . esc_html( $h['h'] ) . '</b><span>' . $h['i'] . '</span><i>' . intval( $h['t'] ) . '°</i><em>💧' . intval( $h['p'] ) . '%</em></div>';
            $n++;
        }
        echo '</div>';
    }
    echo '</div>';

    echo '<div class="cp-m-sub">Elige una ciudad</div><div class="cp-m-grid">';
    $n = 0;
    foreach ( $datos as $d ) {
        $max = 0;
        foreach ( $d['horas'] as $h ) {
            if ( $h['p'] > $max ) {
                $max = $h['p'];
            }
        }
        echo '<button type="button" class="cp-m-chip' . ( $d['nombre'] === $p['nombre'] ? ' cp-m-sel' : '' ) . '" style="--i:' . $n . '" data-nombre="' . esc_attr( $d['nombre'] ) . '" data-ico="' . esc_attr( $d['icono'] ) . '" data-temp="' . intval( $d['temp'] ) . '" data-tema="' . esc_attr( $d['tema'] ) . '" data-noche="' . ( empty( $d['dia'] ) ? '1' : '0' ) . '">';
        echo '<span class="cp-m-cn">' . esc_html( $d['nombre'] ) . '</span><span class="cp-m-ct">' . ( $max >= 30 ? '💧 ' : '' ) . intval( $d['temp'] ) . '°</span></button>';
        $n++;
    }
    echo '</div>';

    echo '<p class="cp-m-cred">💧 = lluvia probable · Datos: <a href="https://open-meteo.com/" target="_blank" rel="noopener">Open-Meteo.com</a></p>';
    echo '</div></div><script>' . $js . '</script>';
}
add_action( 'wp_footer', 'cp_clima_flotante', 99 );
