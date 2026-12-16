# Módulo Externo de Ontología Simple

Este módulo externo de REDCap permite definir un conjunto personalizado de ‘ontologías’ que se puede utilizar para 
proveer funcionalidad de autocompletar un campo de texto, sin necesitar un servidor externo: cada ontología es una
lista estática de pares código/descripción (con sinónimos opcionales) ingresada directamente en la configuración
del módulo. Las ontologías se pueden definir a nivel de sitio o proyecto 
y se puede especificar un valor por defecto que se debe desplegar si no se encuentran resultados. Desde la version 0.4, 
se agregó una opción para intercambiar entre búsqueda por palabras y búsqueda por el texto completo. 

La versión 0.5 introduce soporte para sinónimos y marcando entradas como inactivas.

Para un registro más breve, generado automáticamente commit por commit, ver [CHANGELOG.md](./CHANGELOG.md) (en inglés).

## Requisitos

- PHP 8.0.0 o posterior
- REDCap 15.0.9 o posterior (la primera versión LTS con el framework de Módulos Externos versión 16; en la rama estándar, 14.6.4)

La licencia de este módulo se encuentra bajo el Acuerdo de Licencia de Código Abierto de CSIRO (una variación de la licencia BSD/MIT).

Este módulo externo es un ejemplo muy sencillo que demuestra la funcionalidad autocompletar.  Se puede configurar para aportar una colección de valores para toda la instalación de REDCap o a nivel de proyecto que se pueden referenciar dentro de los formularios.


## Configuración del módulo
Opción predeterminada: descargue el módulo desde el Repositorio de módulos externos de REDCap

Opción 2: descargue el módulo de Github y colóquelo descomprimido en la carpeta de módulos, en un directorio nombrado según la versión descargada, por ej., redcap/modules/simple_ontology_provider_v1.0.0. El módulo se volverá visible en REDCap, dentro de los Módulos Externos, para que lo pueda habilitar y acceder a notificaciones cuando hay actualizaciones disponibles.

La configuración se usa para seleccionar las ontologías que usará localmente. Si la ontología se añade en la configuración del Centro de Control estará disponible en todos los proyectos. Las ontologías específicas para el proyecto se añaden como ajustes del proyecto para el módulo. Si coloca la misma ontología en los módulos externos del centro de control y del proyecto, usará la del proyecto.

No hay límite en el número de ontologías que puede agregar, usando los siguientes campos:

 * `Categoría de la ontología` - Este es el nombre interno para la ontología y debe ser exclusiva para esa ontología.
 * `Nombre de la ontología` - Este es el nombre que se presentará cuando seleccione la ontología en el Diseñador en-línea.
 * `Tipo de búsqueda` - Este menú desplegable se utiliza para seleccionar el algortimo de búsqueda que se quiere utilizar. Las opciones son:
    * `Basado en palabras` - Este es el mecanismo de búsqueda introducido en la versión 0.3 en el cual cada palabra se busca por separado.
    * `Texto completo` - La búsqueda se realiza usando el texto completo sin ningún comportamiento especial para las palabras.
 * `Devolver todos los valores` - Navegar una categoría corta y completamente enumerada sin necesidad de adivinar
   su redacción exacta de búsqueda, en lugar de requerir que el texto ingresado coincida realmente. Ver
   [Devolver todos los valores sin importar el texto de búsqueda](#devolver-todos-los-valores-sin-importar-el-texto-de-búsqueda)
   más abajo para la explicación completa, incluyendo su interacción con `Avisar cuando no hay resultado 'Sin resultado'`.
 * `Códigos prioritarios` - Un código por línea; una entrada coincidente cuyo código aparezca aquí se ordena al
   principio de los resultados de esa categoría, en el orden indicado. Ver [Códigos prioritarios](#códigos-prioritarios)
   más abajo para la explicación completa.
 * `Avisar cuando no hay resultado 'Sin resultado'` - Esta casilla se usa para indicar que debe retornar un valor especial si la búsqueda no obtiene resultados.
 El propósito de esto es permitir que se seleccione la opción y luego activar un campo adicional a través de lógica de ramificación para recibir datos adicionales.
 También se puede usar para seleccionar un valor predeterminado.
 * `Mensaje cuando no hay resultado` - El valor a mostrar para el valor especial devuelto si se habilita la opción `Avisar cuando no hay resultado 'Sin resultado'`.
   Obligatorio cuando esa opción está marcada (puede dejarse en blanco en caso contrario); no puede contener HTML.
 * `Código cuando no hay resultado` - El código del valor especial devuelto si se habilita la opción `Avisar cuando no hay resultado 'Sin resultado'`.
   Obligatorio cuando esa opción está marcada (puede dejarse en blanco en caso contrario); no puede contener HTML ni comillas.
 * `Opciones de valores` - Esto se usa para indicar cómo se presentarán los valores. Las opciones son:
    * `list` - Una lista de valores, separados por una línea nueva. El valor y la descripción son iguales.
    * `bar` - Una lista de códigos y descripciones usando '|' como separador. Cada uno está separado con una línea. OJO: la búsqueda se hace sobre la descripción, no sobre el código.
    * `json` - Un grupo de objetos JSON con valor y descripción. Puede contener otros campos, pero solo se usará el código (code) y la descripción (display). Por ejemplo:
```
[
 { "code" : "Primer Director",      "display" : "William Hartnell",      "periodo" : "1963-11-23 1966-10-29" },
 { "code" : "Segundo Director",     "display" : "Patrick Troughton",     "periodo" : "1966-10-29 1969-06-21" },
 { "code" : "Tercer Director",      "display" : "Jon Pertwee",           "periodo" : "1970-01-03 1974-06-08" },
 { "code" : "Cuarto Director",      "display" : "Tom Baker",             "periodo" : "1974-06-08 1981-03-21" },
 { "code" : "Quinto Director",      "display" : "Peter Davison",         "periodo" : "1981-03-21 1984-03-16" },
 { "code" : "Sexto Director",       "display" : "Colin Baker",           "periodo" : "1984-03-16 1986-12-06" },
 { "code" : "Séptimo Director",     "display" : "Sylvester McCoy",       "periodo" : "1987-09-07 1989-12-06" }
]
```
 * `Valores` - Los valores que se importarán en la ontología. El formato depende del tipo de valores seleccionado.
   Para `json`, el `code` y `display` de cada elemento deben ser una cadena de texto o un número - no un array ni un
   objeto - y se rechazan al guardar en caso contrario.

### Solución de problemas: la sección de ontología no aparece en el Diseñador en línea

Si la sección "Seleccione la ontología local a utilizar" nunca aparece al editar un campo de texto en el Diseñador
en línea - aunque una categoría esté correctamente configurada - revise la página **Configuración General** del
Centro de Control, en la opción **"¿Puede el servidor REDCap acceder a la web (hacer llamadas HTTP salientes)?"**.
Si está configurada como **"No, el servidor REDCap no tiene acceso a la World Wide Web"**, el núcleo de REDCap
(`OntologyManager::buildOntologySelection()`) no devuelve nada para *ningún* proveedor de ontologías registrado,
antes siquiera de llamar a cualquiera de ellos - confirmado leyendo directamente ese método
(`global $allow_outbound_http; if (!$allow_outbound_http) return '';`).

Esto ocurre incluso cuando este módulo no realiza ninguna llamada HTTP saliente por sí mismo - es un proveedor
puramente local, basado en listas estáticas. El propio control del núcleo de REDCap no puede distinguir "un
proveedor de ontologías que necesita internet" (la integración incorporada con BioPortal) de "uno que no lo
necesita" (este módulo); desactiva todo el mecanismo a nivel de sitio según una configuración que, para
administradores que han bloqueado deliberadamente el acceso saliente por razones ajenas, no tiene nada que ver
con este módulo. No hay nada que este módulo (ni ningún otro módulo externo proveedor de ontologías) pueda hacer
al respecto desde fuera del núcleo de REDCap.

### Sinónimos

La versión 0.5 de este modulo introduce soporte para sinónimos. Un sinónimo es una representación textual alternativa 
para un código. El texto del sinónimo también puede ser parte de las búsquedas, pero el rótulo principal siempre será 
devuelto.

Los sinónimos se puede adicionar utilizando los formatos de barras y JSON. Para el formato de barras, los  sinónimos 
se adicionan utilizando barras verticales para separar los sinónimos. Por ejemplo,

```text
fan|Robert Fanning|Bob Fanning|fan
che|Justine Brown|Justine Chen|Jai Li Chen|che
coo|Cooper Derricks|coo
col|Morty Cole|col
```

adiciona el código con un término de búsqueda pero también adiciona versiones alternativas de los nombres. Cualquier 
número de sinónimos pueden ser adicionados, pero para este formato deben estar en la misma línea. 
En el formato JSON, el atributo ‘synonyms’ se utiliza para proveer una lista de sinónimos. La siguiente es la 
definición equivalente en formato JSON:


```json
[
{"code": "fan", "display": "Robert Fanning", "synonyms": ["Bob Fanning", "fan"]},
{"code": "che", "display": "Justine Brown", "synonyms": ["Justine Chen", "Jai Li Chen", "che"]},
{"code": "coo", "display": "Cooper Derricks", "synonyms": ["coo"]},
{"code": "col", "display": "Morty Cole", "synonyms": ["col"]}
]
```

![Searching with a synonym](SimpleOntologySynonym.png)

### Bandera Activo


La versión 0.5 del módulo introduce soporte para una bandera que indica si una entrada está activa. Una entrada donde 
la bandera esté desactivada (active  = false) no aparecerá en los resultados de búsqueda pero todavía es un miembro 
de la ontología y por lo tanto todavía aparecerá si ha sido utilizada en el pasado.

La forma de indicar si una entrada esta activa o no depende del formato utilizado para ingresar los valores. Si el tipo 
de valor es lista o barra entonces la entrada se marca como inactiva adicionando el símbolo `!` al comienzo de la línea. 
Si el código comienza con un `!` entonces puede ser escapado con un `\`

```text
fan|Robert Fanning|Bob Fanning|fan
che|Justine Brown|Justine Chen|Jai Li Chen|che
coo|Cooper Derricks|coo
!col|Morty Cole|col
\!escape|Code with an leading !
```

En el ejemplo de barras de arriba, Morty Cole se considera inactive y no aparecerá como una opción cuando se esté 
seleccionado un elemento de la ontología. El código `!escape` debe ser escapado con un `\`

Para valores json, el valor se adiciona a través del atributo activo.

```json
[
{"code": "fan", "display": "Robert Fanning", "synonyms": ["Bob Fanning", "fan"]},
{"code": "che", "display": "Justine Brown", "synonyms": ["Justine Chen", "Jai Li Chen", "che"]},
{"code": "coo", "display": "Cooper Derricks", "synonyms": ["coo"]},
{"code": "col", "display": "Morty Cole", "active": false, "synonyms": ["col"]}
]
```

Este es el equivalente en formato json. Si el atributo active no está presente o su valor es diferente a false la 
entrada se considerará activa.

![SimpleOntology Settings](SimpleOntologySettings.es.png)

## Búsqueda basada en palabras
La funcionalidad de autocompletar implementada por el módulo siempre hará una búsqueda de texto simple en el texto de despliegue para el texto ingresado. En la versión 0.3, un mecanismo basado en palabras fue implementado, pero en la versión 0.4 una nueva opción ha sido agregada para seleccionar entre búsqueda por palabras y búsqueda por el texto completo.
Para la búsqueda basada en palabras, en vez de buscar una cadena de texto que corresponda de manera exacta, el módulo buscará cada palabra en la consulta por separado y devolverá todos los resultados ordenados por el número de palabras que coincidieron y después por la posición donde fueron encontradas.
Este comportamiento tiene el effecto secundario de que algunos resultados parciales pueden no ser resaltados en la interfaz gráfica. La interfaz gráfica de autocompletar en REDCap toma el término de búsqueda utilizado y resalta la parte correspondiente del texto en el menú deplegable.

Por tanto, si busca coronav obtiene como resultado:
- *Coronav*irus aviar
- *Coronav*irus bovino
- *Coronav*irus canino

La porción 'coronav' de cada opción quedará resaltada.

Pero si busca 'tuberculosis bacteria' y obtiene como resultado:  
- 10044772: Tuberculosis suprarrenal, confirmada por cultivo bacteriano
- 10044780: Tuberculosis vesical, confirmada por cultivo bacteriano
- 10044799: Tuberculosis ótica, confirmada por cultivo bacteriano

No se resaltará ningún resultado, por cuanto se resaltan solamente los resultados coincidentes. 



El modulo procesa los códigos y los rótulos en un arreglo asociativo antes de retornar los resultados de búsqueda. 
Si varias entradas tienen el mismo código entonces la última entrada sobrescribirá las entradas existentes.

### Devolver todos los valores sin importar el texto de búsqueda

Tanto la búsqueda basada en palabras como la de texto completo requieren que el texto ingresado aparezca
realmente en algún lugar del texto de despliegue o los sinónimos de una entrada - lo cual tiene sentido para una
lista grande, pero hace difícil navegar una lista corta y completamente enumerada (por ejemplo, una escala de
frecuencia con valores como "Nunca", "Rara vez", "Semanalmente"), ya que el usuario debe conocer de antemano la
redacción exacta de un valor para poder encontrarlo. Al marcar **Return all values** (Devolver todos los valores)
en una categoría se elimina ese requisito: cada
entrada activa y no oculta siempre se incluye en los resultados de esa categoría (hasta el límite de resultados
del campo), y las entradas que sí coinciden con el texto ingresado se siguen ordenando primero - solo cambia su
orden relativo, no se agrega ni se quita nada de lo que una búsqueda normal ya habría mostrado.

**Interacción con `Avisar cuando no hay resultado 'Sin resultado'`:** esa opción se activa cuando el número de resultados es menor
que el límite de resultados del campo, no solo cuando no hay ninguno (ver más abajo) - para una categoría corta
y completamente enumerada, que es exactamente para lo que sirve `Return all values`, esto significa que su valor
de reemplazo normalmente aparecerá junto con los resultados reales de cada búsqueda, no solo cuando no coincida
nada. Marcar ambas opciones en la misma categoría probablemente no logre lo que se busca.

### Códigos prioritarios
**Códigos prioritarios** (un código por línea) ordena una entrada coincidente al principio de los resultados de
búsqueda de esa categoría, por delante de cualquier otra coincidencia, en el orden en que se listan los códigos -
útil para destacar los valores más elegidos de una categoría incluso cuando varias entradas coinciden igual de
bien con el texto ingresado. Solo se considera el código, no el texto de visualización ni los sinónimos.

Los códigos prioritarios solo reordenan entre las entradas que ya califican para esa búsqueda - incluir un código
aquí no hace, por sí solo, que aparezca. Sin `Return all values`, una entrada todavía debe coincidir realmente con
el texto ingresado; con `Return all values` activado, aparece igual que cualquier otra entrada sin coincidencia,
solo que ordenada al frente si también está listada como código prioritario.

A diferencia de los códigos prioritarios de `advanced_fhir_ontology_provider` y `redcap_fhir_ontology_provider`,
aquí no hay una opción de "captura adicional" que configurar: esos módulos solo reciben un subconjunto de
resultados de un servidor FHIR externo, por lo que un código prioritario necesita margen adicional para tener
alguna posibilidad de ser incluido. Los valores de este módulo son siempre locales y ya están todos disponibles,
así que los códigos prioritarios aquí son simplemente un reordenamiento del conjunto completo - no hay nada que
ajustar.

- ***CAMBIO IMPORTANTE: ahora se recorta el espacio en blanco al inicio/final de un código*** - Antes de los
  códigos prioritarios, el espacio en blanco de un código nunca se comparaba con nada más - se aceptaba y se usaba
  de manera consistente en todos los lugares donde importaba (como el valor almacenado del campo, y como clave de
  búsqueda de su propia etiqueta), por lo que un espacio incidental al inicio o al final de un código (fácil de
  introducir al pegar desde una hoja de cálculo, por ejemplo `C1 |Semanal`) era inofensivo. `Códigos prioritarios`
  y `@HIDECHOICE` son lo primero que necesita que un código escrito en una configuración coincida con un código
  extraído de una lista de `Valores` completamente distinta, y es ahí donde una diferencia accidental de espacios
  entre ambos impide silenciosamente la coincidencia. Los códigos de `Valores` para los tres formatos (`list`,
  `bar`, `json`) ahora se recortan, para que esa comparación cruzada sea confiable.
  **Si alguna categoría existente tiene un código con ese espacio en blanco incidental en sus `Valores`, y un
  registro ya almacenó ese valor literal sin recortar**, ese registro mostrará su valor almacenado sin procesar en
  lugar de la etiqueta configurada después de actualizar (la búsqueda de código a etiqueta ahora usa como clave el
  código recortado). Si depende de códigos que incluyen deliberadamente espacios al inicio o al final, revise los
  `Valores` de sus categorías antes de actualizar.

## Soporte de @HIDECHOICE

El soporte para la etiqueta de acción (action tag) `@HIDECHOICE` fue agregado a este módulo en la versión 0.5.
Esta etiqueta está disponible para los campos de selección para indicar que una opción no debe ser mostrada. Esto se 
puede lograr de manera global en este módulo utilizando la bandera active para marcar un código como inactivo. 
La etiqueta @HIDECHOICE, sin embargo, se especifica a nivel de campo. El valor solo se dejará de mostrar para el campo 
donde se utilizó la etiqueta. El conjunto de valores que se quieren esconder se especifican utilizando una lista 
separada por comas. El módulo considera todas las entradas @HIDECHOICE encontradas en las propiedades de anotación del campo.

```text
@HIDECHOICE='code1,code2'
```
![Adding the @HIDECHOICE action tag](SimpleOntologyHideChoice.png)

**Corregido: `@HIDECHOICE` se ignoraba silenciosamente en cada búsqueda real de autocompletar.** La ruta rápida
en memoria de `getHideChoice()` leía la anotación del campo desde
`$Proj->metadata[$field]['field_annotation']`, pero los metadatos en memoria reales del proyecto en REDCap
almacenan ese valor bajo el nombre de columna original de la base de datos, `misc` - `field_annotation` es un
nombre de clave que solo existe en el arreglo que retorna `REDCap::getDataDictionary()`. Debido a que la
verificación de *presencia* de la ruta rápida (`isset($Proj->metadata[$field])`) igual se cumplía, nunca pasaba
a la rama (correcta) de `getDataDictionary()` - simplemente retornaba silenciosamente ninguna anotación, y por
lo tanto ningún código oculto, en cada solicitud real. Esto estuvo roto desde que se introdujo `@HIDECHOICE` en
la versión 0.5; solo parecía funcionar en la propia suite de pruebas del módulo, cuyos simulacros (fakes)
cometían el mismo error con `field_annotation`.

**Agregado: `@SIMPLE-ONTOLOGY-HIDECHOICE`, un segundo nombre de etiqueta para el mismo propósito.**
`@HIDECHOICE` es también una etiqueta de acción propia e integrada de REDCap (para un propósito distinto, en
campos de selección reales), y una etiqueta de acción provista por un módulo cuyo nombre coincide con una
etiqueta integrada se descarta silenciosamente de la ventana emergente "@ Action Tags" de REDCap en lugar de
mostrarse - por lo que el uso que este módulo hace de `@HIDECHOICE` nunca podía documentarse ahí.
`@SIMPLE-ONTOLOGY-HIDECHOICE` es un nuevo nombre de etiqueta, sin conflicto, reconocido para exactamente el
mismo propósito, y registrado en esa ventana emergente; ambos nombres son soportados y pueden combinarse
libremente en el mismo campo:
```text
@SIMPLE-ONTOLOGY-HIDECHOICE='code1,code2'
```

**El uso de "piping" no es compatible, y actualmente no es posible, en el argumento de ninguna de las dos
etiquetas** (por ejemplo, `@HIDECHOICE='[otro_campo]'` para ocultar un código elegido según la respuesta de otro
campo). La propia etiqueta `@HIDECHOICE` integrada de REDCap resuelve el piping en su argumento mediante
`Piping::replaceVariablesInLabel($texto, $record, $event_id, $instance, ...)`, que necesita saber qué registro se
está editando en ese momento. Las etiquetas de este módulo se leen dentro de
`DataEntry/web_service_auto_suggest.php` - el mismo endpoint real al que llega cada búsqueda de este campo - y la
solicitud de ese endpoint nunca incluye un identificador de registro, evento o instancia; el propio JavaScript de
REDCap solo le envía `term`, `field` y `pid`. No hay ningún contexto de registro disponible para resolver el
piping desde aquí, sin importar cómo este módulo interprete la etiqueta, por lo que esto no es una funcionalidad
pendiente sino una limitación del propio punto de integración - solo sería posible si una futura versión de
REDCap comenzara a incluir el contexto del registro en esa solicitud.

## Actualizar la caché

REDCap guarda en caché el texto de visualización de cada código la primera vez que un proyecto lo
utiliza, y a partir de ese momento lee de esa caché en lugar de volver a consultar a este módulo.
Esto significa que, después de editar los valores de una categoría, los registros existentes pueden
seguir mostrando el texto *anterior* hasta que se corrija la caché - ver la
[issue #10](https://github.com/aehrc/redcap_simple_ontology_provider/issues/10).

Se proporcionan dos enlaces para solucionar esto, según dónde se defina la categoría:

- **Refresh Ontology Cache** (una página de proyecto, dentro de la configuración de Módulos
  Externos del proyecto) actualiza las entradas en caché de las categorías propias del proyecto.
  Puede usarla cualquier persona que ya pueda configurar los ajustes de proyecto de este módulo.
- **Simple Ontology: Refresh Cache** (una página del Centro de Control, solo para administradores
  de REDCap) actualiza las entradas en caché de una categoría del sitio, en todos los proyectos que
  alguna vez hayan guardado en caché un valor de esa categoría. Un proyecto que haya definido su
  propia categoría a nivel de proyecto con el mismo nombre se omite aquí - use la página propia de
  ese proyecto en su lugar, para que su caché se corrija con sus propios valores y no con los del
  sitio.

![Enlace Refresh Ontology Cache en el panel de Módulos Externos del proyecto](SimpleOntologyCacheRefreshLink.png)

Ambas páginas funcionan igual: elija una categoría, revise las entradas cuya etiqueta en caché ya no
coincide con lo que la categoría define actualmente (un código que ya no existe en la categoría se
deja intacto, ya que no hay un valor correcto con el cual reemplazarlo), y luego aplique la
corrección a las que confirme.

La actualización solo cambia el texto que REDCap muestra para un código. Nunca cambia el código
guardado en un registro, así que un registro cuyo código haya editado o eliminado desde entonces
conserva ese código anterior - actualice esos registros usted mismo si necesitan el nuevo.

![Página Refresh Ontology Cache mostrando los cambios de etiqueta propuestos](SimpleOntologyCacheRefreshPreview.png)

Si guarda una categoría con valores distintos a los que tenía antes, el módulo lo recuerda y muestra
un aviso - tanto la próxima vez que abra el diálogo de configuración de este módulo, como
preseleccionando esa categoría la próxima vez que abra la página de actualización correspondiente -
para que no tenga que acordarse de revisarlo usted mismo.

Un administrador de REDCap puede desactivar todo este mecanismo con la configuración de sistema
**Disable ontology cache refresh** (Desactivar la actualización de la caché de ontologías). Al
marcarla se eliminan ambos enlaces, se detiene el aviso al guardar y se rechazan las acciones
subyacentes directamente. Está desmarcada por defecto, por lo que la funcionalidad está disponible
salvo que un administrador decida explícitamente lo contrario.

## Proveedor de ontología

Como parte de REDCap v8.8.1 se agregó un punto de extensión para permitir que los módulos externos puedan ofrecer servicios de ontologías (*'Ontology Provider'*). Funciona de manera similar al mecanismo del BioPortal de ontologías, pero permite cargar terminologías/vocabularios alternativos. La función principal de un Proveedor de ontologías es la de recibir un término de búsqueda y mostrar las coincidencias de código y descripción.

Este módulo es un ejemplo muy sencillo de un módulo externo que aporta esta funcionalidad. 

Para funcionar como Proveedor de ontologías, el módulo externo debe:

  * Implementar la interfaz de Proveedor de ontología
  * Registrarse con el Gestor de ontologías
  * Registrarse para cada *'page hook'*. (El Diseñador en línea no tiene sus propios ganchos o *'hooks'*)

### Interfaz del Proveedor de ontologías

Un Proveedor de ontologías permite que un tercero ofrezca una o más ontologías, como lo hace Bioportal o fhir.

Esta ontología se especifica en la definición de un campo como el *'enum_element'* y se mantendrá persistente usando la forma servicio:categoría

El nombre del servicio seleccionado determinará cuál proveedor de ontología será usado.

#### Seleccionando la ontología:

Seleccionar la ontología es un proceso de dos pasos, primero se selecciona un servicio de la lista de proveedores disponibles y esto permitirá la selección de una categoría del servicio. El proveedor debe producir una secuencia que existirá dentro de 
un div oculto para el servicio que que se mostrará cuando el servicio se muestre, este div contendrá los elementos ui para seleccionar la categoría del servicio. Una vez hecha la selección, la ui debe llamar una función javascript update_ontology_selection($service, $category), que habilitará un elemento de forma oculto usado para configurar el valor en el campo. De manera adicional, el proveedor podría querer incluir una función javascript
que será llamada cuando el campo se poble para que la ui pueda reflejar la selección actual. Esta función debe tomar la forma <service>_ontology_changed(service, category).

#### Búsqueda dentro de una ontología:

   El proveedor aporta el mecanismo usado por autocompletar para que busque la ontología. Este método hace que cualquier petición ajax devuelva los valores y la etiqueta que va junto con la selección.

## Configuración predeterminada

Estos son los valores predeterminados. No hace falta modificarlos en una instalación normal

```
interface OntologyProvider {

  /**
    * return the name of the ontology service as it will be display on the service selection
    * drop down.
    */
  public function getProviderName();

  /**
    return the prefex used to denote ontologies provided by this provider.
   */
  public function getServicePrefix();

  /**
    * Return a string which will be placed in the online designer for
    * selecting an ontology for the service.
    * When an ontology is selected it should make a javascript call to 
    * update_ontology_selection($service, $category)
    *
    * The provider may include a javascript function
    * <service>_ontology_changed(service, category)
    * which will be called when the ontology selection is changed. This function
    * would update any UI elements is the service matches or clear the UI elemements
    * if they do not.
    */
  public function getOnlineDesignerSection();

  /**
   * Search API with a search term for a given ontology
   * Returns array of results with Notation as key and PrefLabel as value.
   */
  public function searchOntology($category, $search_term, $result_limit);


  /**
   *  Takes the value and gives back the label for the value.
   */
  public function getLabelForValue($category, $value);
```

### Registro con el Gestor de ontologías

Una vez que un módulo externo tiene la implementación de Proveedor de ontologías, el siguiente paso es asegurar que el proveedor está registrado para el uso. Esto se hace usando el código 
```
      // register with OntologyManager
      $manager = \OntologyManager::getOntologyManager();
      $manager->addProvider($provider);
```

### Registro para un 'every page hook'
Para que el proveedor de ontologías esté disponible el módulo externo necesita registrarse para redcap_every_page hook. En este módulo el proveedor de ontologías está registrado cuando se construye el módulo, por lo que nada debe suceder durante la función hook, puesto que el registro ya se llevó a cabo.

En el archivo config.json del módulo externo añada:
```
"permissions": [
        "redcap_every_page_before_render"
    ],
```

En el módulo externo añada:
```
 public function redcap_every_page_before_render ( $project_id ){
  }
```

