from __future__ import annotations

from dataclasses import dataclass, field
from decimal import Decimal, InvalidOperation
import difflib
from functools import lru_cache
import re
from typing import Any
import unicodedata

import numpy as np
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics.pairwise import cosine_similarity
from sklearn.pipeline import FeatureUnion, Pipeline

TRANSLATE_FROM = "áéíóúüñ"
TRANSLATE_TO = "aeiouun"

SHORT_ALLOWED_TOKENS = {"ia", "ml", "qr", "js", "go", "c"}

SPANISH_STOPWORDS = {
    "a",
    "acerca",
    "al",
    "algo",
    "algun",
    "alguna",
    "algunas",
    "alguno",
    "algunos",
    "alla",
    "aqui",
    "asi",
    "ayuda",
    "ayudame",
    "barata",
    "baratas",
    "barato",
    "baratos",
    "bs",
    "bolivianos",
    "buen",
    "buena",
    "buenas",
    "bueno",
    "buenos",
    "busca",
    "buscando",
    "buscar",
    "busco",
    "cara",
    "caras",
    "caro",
    "caros",
    "catalogo",
    "categoria",
    "categorias",
    "como",
    "compra",
    "comprar",
    "con",
    "consulta",
    "consultar",
    "cual",
    "cuales",
    "cuanta",
    "cuantas",
    "cuanto",
    "cuantos",
    "cuarta",
    "cuarto",
    "cuesta",
    "cuestan",
    "dame",
    "de",
    "debajo",
    "deberia",
    "del",
    "desde",
    "detalle",
    "detalles",
    "dia",
    "diario",
    "dias",
    "dime",
    "disponible",
    "disponibles",
    "donde",
    "economica",
    "economicas",
    "economico",
    "economicos",
    "ejemplar",
    "ejemplares",
    "el",
    "ella",
    "ellas",
    "ellos",
    "en",
    "entre",
    "es",
    "esa",
    "esas",
    "ese",
    "esos",
    "esta",
    "estan",
    "estas",
    "este",
    "estos",
    "favor",
    "funciona",
    "funcionan",
    "genero",
    "generos",
    "gracias",
    "gusta",
    "gusto",
    "hablame",
    "hasta",
    "hay",
    "hola",
    "hora",
    "horas",
    "info",
    "informacion",
    "inventario",
    "la",
    "las",
    "lectura",
    "leer",
    "libreria",
    "libro",
    "libros",
    "lista",
    "llevar",
    "lo",
    "los",
    "mas",
    "maximo",
    "me",
    "mejor",
    "mejores",
    "menor",
    "menos",
    "mensual",
    "mensualidad",
    "mes",
    "minimo",
    "modalidad",
    "modalidades",
    "mostrar",
    "muestra",
    "muestrame",
    "necesito",
    "no",
    "noches",
    "novedad",
    "novedades",
    "o",
    "opcion",
    "opciones",
    "otra",
    "otras",
    "otro",
    "otros",
    "para",
    "parece",
    "parecida",
    "parecidas",
    "parecido",
    "parecidos",
    "pase",
    "pases",
    "pausa",
    "pausar",
    "pero",
    "plan",
    "planes",
    "poco",
    "podrias",
    "popular",
    "populares",
    "por",
    "precio",
    "precios",
    "primera",
    "primero",
    "puede",
    "pueden",
    "puedes",
    "puedo",
    "que",
    "queda",
    "quedan",
    "quiero",
    "quinta",
    "quinto",
    "recomendacion",
    "recomendaciones",
    "recomendar",
    "recomendarme",
    "recomienda",
    "recomiendame",
    "recomiendan",
    "recomiendas",
    "recomienden",
    "resumen",
    "sala",
    "saludos",
    "se",
    "seccion",
    "secciones",
    "segunda",
    "segundo",
    "si",
    "similar",
    "similares",
    "sin",
    "sinopsis",
    "sobre",
    "solo",
    "solamente",
    "son",
    "stock",
    "su",
    "sugerencia",
    "sugerencias",
    "sugiere",
    "sugiereme",
    "sus",
    "suscripcion",
    "tal",
    "tambien",
    "tarde",
    "tardes",
    "tarifa",
    "tarifas",
    "tema",
    "temas",
    "tendra",
    "tendran",
    "tener",
    "tengo",
    "tercera",
    "tercero",
    "tiempo",
    "tiene",
    "tienen",
    "tienes",
    "tipo",
    "tipos",
    "titulo",
    "titulos",
    "todo",
    "todos",
    "top",
    "ultima",
    "ultimo",
    "un",
    "una",
    "unas",
    "uno",
    "unos",
    "vale",
    "valen",
    "vendido",
    "vendidos",
    "venta",
    "ventas",
    "ver",
    "vigencia",
    "y",
    "ya",
}

# Expansión semántica ligera del dominio editorial (normalizada sin tildes)
DOMAIN_SYNONYMS: dict[str, list[str]] = {
    "programar": ["programacion", "software", "codigo"],
    "codigo": ["programacion", "software"],
    "coding": ["programacion", "software"],
    "dev": ["programacion", "desarrollo", "software"],
    "desarrollador": ["programacion", "software"],
    "informatica": ["programacion", "software", "algoritmos"],
    "sistemas": ["programacion", "software", "datos"],
    "web": ["laravel", "vue", "programacion"],
    "backend": ["laravel", "datos", "programacion"],
    "frontend": ["vue", "programacion"],
    "bdd": ["datos", "postgresql"],
    "sql": ["datos", "postgresql"],
    "ia": ["inteligencia", "artificial", "machine"],
    "ai": ["inteligencia", "artificial", "machine"],
    "ml": ["machine", "learning", "python"],
    "novela": ["literatura"],
    "novelas": ["literatura", "novela"],
    "ficcion": ["literatura", "novela"],
    "cuentos": ["literatura", "relato"],
    "clasicos": ["literatura", "clasica"],
    "bolivia": ["boliviana", "cochabamba"],
    "boliviano": ["boliviana", "cochabamba"],
    "boliviana": ["literatura", "cochabamba"],
    "latinoamerica": ["latinoamericano", "latinoamericanas"],
    "espacio": ["astronomia", "universo", "cosmos"],
    "universo": ["cosmos", "astronomia", "ciencia"],
    "fisica": ["cuantica", "relatividad", "ciencia"],
    "biologia": ["genetica", "gen", "ciencia"],
    "ciencia": ["cientifica", "tecnologia"],
    "tecnologia": ["ciencia", "algoritmos"],
    "filosofia": ["estoicismo", "etica", "moral"],
    "estoico": ["estoicismo", "marco aurelio", "meditaciones"],
    "estoicismo": ["filosofia", "meditaciones"],
    "historia": ["civilizaciones", "humanidad", "filosofia"],
    "negocio": ["negocios", "empresas", "emprendimientos"],
    "empresa": ["empresas", "negocios", "startup"],
    "emprender": ["emprendimientos", "startup", "negocios"],
    "emprendimiento": ["startup", "negocios"],
    "dinero": ["finanzas", "economia", "contabilidad"],
    "finanzas": ["contabilidad", "economia", "negocios"],
    "ahorrar": ["finanzas", "economia", "dinero", "negocios"],
    "ahorro": ["finanzas", "economia", "dinero"],
    "inversion": ["finanzas", "economia", "negocios"],
    "invertir": ["finanzas", "economia", "negocios"],
    "suspenso": ["misterio", "literatura", "novela"],
    "thriller": ["misterio", "literatura", "novela"],
    "arquitectura": ["programacion", "software", "patrones"],
    "productividad": ["negocios", "habitos", "gestion"],
    "liderazgo": ["negocios", "empresas", "gestion"],
    "etica": ["filosofia", "moral", "historia"],
    "economia": ["negocios", "finanzas"],
    "productividad": ["habitos", "negocios"],
    "habitos": ["productividad", "conductual"],
    "psicologia": ["conductual", "sesgos", "cognitivos"],
}

# Dataset liviano en español para clasificar intenciones con scikit-learn (<15 ms en CPU)
INTENT_TRAINING_SAMPLES: list[tuple[str, str]] = [
    # saludo
    ("hola", "saludo"),
    ("hola buenas", "saludo"),
    ("buenos dias", "saludo"),
    ("buenas tardes", "saludo"),
    ("buenas noches", "saludo"),
    ("hey hola que tal", "saludo"),
    ("saludos", "saludo"),
    ("holi", "saludo"),
    ("que tal como estas", "saludo"),
    # ayuda
    ("ayuda", "ayuda"),
    ("que puedes hacer", "ayuda"),
    ("en que me puedes ayudar", "ayuda"),
    ("como funcionas", "ayuda"),
    ("que consultas puedo hacerte", "ayuda"),
    ("como te uso", "ayuda"),
    ("que sabes hacer", "ayuda"),
    ("cuales son tus funciones", "ayuda"),
    # tarifas_y_pases
    ("cuanto cuesta el pase por hora", "tarifas_y_pases"),
    ("tarifas de sala de lectura", "tarifas_y_pases"),
    ("cuales son las tarifas", "tarifas_y_pases"),
    ("precio del pase diario", "tarifas_y_pases"),
    ("precio del pase hasta el cierre", "tarifas_y_pases"),
    ("cuanto cuesta el pase hasta el cierre", "tarifas_y_pases"),
    ("cuanto vale la suscripcion mensual", "tarifas_y_pases"),
    ("cuanto cuesta entrar a la sala de lectura", "tarifas_y_pases"),
    ("como funciona el pase por hora", "tarifas_y_pases"),
    ("se puede pausar el pase por hora", "tarifas_y_pases"),
    ("cuanto dura el pase mensual", "tarifas_y_pases"),
    ("cual es la vigencia de los pases", "tarifas_y_pases"),
    ("precios de pases y membresias", "tarifas_y_pases"),
    ("cuanto cuestan 3 horas en sala", "tarifas_y_pases"),
    # listar_categorias
    ("que categorias tienen", "listar_categorias"),
    ("que generos de libros manejan", "listar_categorias"),
    ("cuales son las secciones de la libreria", "listar_categorias"),
    ("que tipos de libros hay", "listar_categorias"),
    ("lista de categorias del catalogo", "listar_categorias"),
    ("de que temas tienen libros", "listar_categorias"),
    ("ver categorias disponibles", "listar_categorias"),
    # listar_autores
    ("que autores tienen", "listar_autores"),
    ("cuales son los autores del catalogo", "listar_autores"),
    ("lista de autores disponibles", "listar_autores"),
    ("que escritores manejan", "listar_autores"),
    ("autores recomendados", "listar_autores"),
    # horarios_ubicacion
    ("cual es el horario de atencion", "horarios_ubicacion"),
    ("a que hora abren y cierran", "horarios_ubicacion"),
    ("donde estan ubicados", "horarios_ubicacion"),
    ("cual es la direccion de la libreria", "horarios_ubicacion"),
    ("abren los sabados", "horarios_ubicacion"),
    # limitaciones
    ("cuales son tus limitaciones", "limitaciones"),
    ("que no puedes hacer", "limitaciones"),
    ("alcance y limitaciones del asistente", "limitaciones"),
    ("puedo comprar o pagar por este chat", "limitaciones"),
    ("puedo reservar un libro por aqui", "limitaciones"),
    # mas_vendidos
    ("cuales son los libros mas vendidos", "mas_vendidos"),
    ("que me recomiendas leer", "mas_vendidos"),
    ("recomiendame un buen libro", "mas_vendidos"),
    ("cuales son los libros mas populares", "mas_vendidos"),
    ("top ventas de la libreria", "mas_vendidos"),
    ("que libros se venden mas", "mas_vendidos"),
    ("dame tus mejores recomendaciones", "mas_vendidos"),
    ("los favoritos de los clientes", "mas_vendidos"),
    ("que sugieres comprar", "mas_vendidos"),
    # similares
    ("libros parecidos a clean code", "similares"),
    ("algo similar a 1984", "similares"),
    ("si me gusto sapiens que mas puedo leer", "similares"),
    ("otros libros como rayuela", "similares"),
    ("recomendaciones parecidas a habitos atomicos", "similares"),
    ("que se parece a cosmos", "similares"),
    ("del estilo de pedro paramo", "similares"),
    ("libros relacionados con el metodo lean startup", "similares"),
    # busqueda_catalogo
    ("libros de programacion", "busqueda_catalogo"),
    ("tienen cien anos de soledad", "busqueda_catalogo"),
    ("busco libros de gabriel garcia marquez", "busqueda_catalogo"),
    ("novelas de menos de 100 bs", "busqueda_catalogo"),
    ("libros disponibles en sala", "busqueda_catalogo"),
    ("tienen clean code para comprar", "busqueda_catalogo"),
    ("busco algo de inteligencia artificial", "busqueda_catalogo"),
    ("libros baratos de historia", "busqueda_catalogo"),
    ("tienen libros de finanzas y negocios", "busqueda_catalogo"),
    ("quiero comprar un libro de python", "busqueda_catalogo"),
    ("que libros hay de carl sagan", "busqueda_catalogo"),
    ("isbn 978-0132350884", "busqueda_catalogo"),
    # seguimiento (solo se usa si existe contexto previo)
    ("cual es el mas barato", "seguimiento"),
    ("cual es el mas caro", "seguimiento"),
    ("alguno de esos esta en sala", "seguimiento"),
    ("solo los disponibles para comprar", "seguimiento"),
    ("cuanto cuesta el primero", "seguimiento"),
    ("hablame del segundo", "seguimiento"),
    ("muestrame otros", "seguimiento"),
    ("y alguno menos de 100 bs", "seguimiento"),
    ("algo parecido al primero", "seguimiento"),
    ("dame mas opciones de esos", "seguimiento"),
]


@dataclass
class ChatFilters:
    isbn: str | None = None
    precio_min: Decimal | None = None
    precio_max: Decimal | None = None
    orden_precio: str | None = None  # "asc" | "desc"
    solo_sala: bool = False
    solo_venta: bool = False
    pide_tarifas: bool = False
    pide_reglas_pase: bool = False
    horas_solicitadas: int | None = None
    referencia_ordinal: int | None = None
    pide_otros: bool = False
    pide_similares: bool = False
    pide_mas_vendidos: bool = False


@dataclass
class ScoredBook:
    book: dict[str, Any]
    score: float
    matched_by_fuzzy: bool = False


@dataclass
class ChatContext:
    ultimos_libro_ids: list[int] = field(default_factory=list)
    ultima_categoria: str | None = None
    ultima_intencion: str | None = None
    ultima_modalidad: str | None = None  # "sala" | "venta" | None

    @classmethod
    def from_dict(cls, raw: dict[str, Any] | None) -> "ChatContext":
        if not isinstance(raw, dict):
            return cls()
        ids: list[int] = []
        for item in raw.get("ultimos_libro_ids") or []:
            try:
                val = int(item)
                if val > 0 and val not in ids:
                    ids.append(val)
            except (TypeError, ValueError):
                continue
        categoria = raw.get("ultima_categoria")
        intencion = raw.get("ultima_intencion")
        modalidad = raw.get("ultima_modalidad")
        return cls(
            ultimos_libro_ids=ids[:12],
            ultima_categoria=str(categoria).strip() if categoria else None,
            ultima_intencion=str(intencion).strip() if intencion else None,
            ultima_modalidad=modalidad if modalidad in ("sala", "venta") else None,
        )

    def to_dict(self) -> dict[str, Any]:
        return {
            "ultimos_libro_ids": self.ultimos_libro_ids[:8],
            "ultima_categoria": self.ultima_categoria,
            "ultima_intencion": self.ultima_intencion,
            "ultima_modalidad": self.ultima_modalidad,
        }

    @property
    def has_books(self) -> bool:
        return len(self.ultimos_libro_ids) > 0

    @property
    def has_any(self) -> bool:
        return self.has_books or bool(self.ultima_categoria)


def normalize_text(text: str) -> str:
    """Convierte a minúsculas y elimina tildes/diacríticos (incluye ñ -> n)."""
    decomposed = unicodedata.normalize("NFKD", text.lower())
    return "".join(ch for ch in decomposed if not unicodedata.combining(ch))


def stem_spanish_token(token: str) -> str:
    """Normalización morfológica ligera para plurales frecuentes en español."""
    if len(token) < 5 or token.isdigit():
        return token
    if token.endswith("ces") and len(token) >= 6:
        return token[:-3] + "z"
    if token.endswith("iones") and len(token) >= 7:
        return token[:-2]  # ediciones -> edicion
    if token.endswith("es") and len(token) >= 6 and token[-3] in "lrndzj":
        return token[:-2]  # patrones -> patron, autores -> autor
    if token.endswith("s") and not token.endswith(("ss", "us", "is")) and len(token) >= 5:
        return token[:-1]  # novelas -> novela, algoritmos -> algoritmo
    return token


def _parse_decimal(raw: str) -> Decimal | None:
    cleaned = raw.replace(",", ".").strip()
    try:
        val = Decimal(cleaned)
        if val >= 0:
            return val
    except InvalidOperation:
        return None
    return None


def extract_filters(mensaje: str) -> ChatFilters:
    """Extrae entidades numéricas, modalidad de stock, ISBN y señales de intención vía regex."""
    norm = normalize_text(mensaje)
    tokens = set(re.findall(r"[a-z0-9]+", norm))
    filters = ChatFilters()

    # ISBN (10 o 13 dígitos con guiones opcionales, empezando por 978/979 o prefijado por isbn)
    isbn_match = re.search(r"\b(?:97[89][-\s]?(?:\d[-\s]?){10})\b", norm)
    if not isbn_match:
        isbn_match = re.search(r"\bisbn[:\s#-]*([0-9xX-]{10,17})\b", norm)
        if isbn_match:
            filters.isbn = re.sub(r"[^0-9x]", "", isbn_match.group(1))
    else:
        filters.isbn = re.sub(r"[^0-9]", "", isbn_match.group(0))

    # Rango de precio: "entre 80 y 150", "de 80 a 150 bs"
    rango_match = re.search(
        r"\b(?:entre|de)\s+(\d+(?:[.,]\d+)?)\s+(?:y|a|hasta)\s+(\d+(?:[.,]\d+)?)(?:\s*(?:bs|bolivianos))?\b",
        norm,
    )
    if rango_match:
        p1 = _parse_decimal(rango_match.group(1))
        p2 = _parse_decimal(rango_match.group(2))
        if p1 is not None and p2 is not None:
            filters.precio_min = min(p1, p2)
            filters.precio_max = max(p1, p2)
    else:
        # Precio máximo: "menos de 100", "hasta 150", "menor a 120", "maximo 90", "por debajo de 100"
        max_match = re.search(
            r"(?:menos\s+de|menor(?:es)?\s+(?:a|que|de)|hasta|maximo(?:\s+de)?|debajo\s+de|no\s+mas\s+de|<=)\s*(\d+(?:[.,]\d+)?)(?:\s*(?:bs|bolivianos))?\b",
            norm,
        )
        if max_match:
            filters.precio_max = _parse_decimal(max_match.group(1))

        # Precio mínimo: "mas de 100", "mayor a 120", "desde 80", "minimo 90", ">= 100"
        min_match = re.search(
            r"(?:mas\s+de|mayor(?:es)?\s+(?:a|que|de)|desde|minimo(?:\s+de)?|al\s+menos|>=)\s*(\d+(?:[.,]\d+)?)(?:\s*(?:bs|bolivianos))?\b",
            norm,
        )
        if min_match:
            filters.precio_min = _parse_decimal(min_match.group(1))

    # Orden por precio (evita falsos positivos como "Carl", "Carlos", "carrera" y contempla negaciones)
    if re.search(
        r"\b(mas\s+barat[oa]s?|barat[oa]s?|baratisim[oa]s?|economic[oa]s?|menor\s+precio|accesibles?|(?:no\s+(?:quiero|busco|sean|tan|muy)?\s*(?:libros?\s+)?|sin\s+(?:libros?\s+)?)car[oa]s?)\b",
        norm,
    ):
        filters.orden_precio = "asc"
    elif re.search(
        r"\b((?:el\s+|la\s+|los\s+|las\s+)?mas\s+car[oa]s?|car[oa]s?|carisim[oa]s?|mayor\s+precio|mas\s+costos[oa]s?|costos[oa]s?|premium)\b",
        norm,
    ):
        filters.orden_precio = "desc"

    # Modalidad sala vs compra/venta
    if (
        "sala" in tokens
        or re.search(r"\bleer\s+(?:aqui|aca|en\s+la\s+biblioteca|en\s+sala)\b", norm) is not None
    ):
        filters.solo_sala = True
    if (
        bool(tokens & {"comprar", "compra", "venta", "llevar"})
        or re.search(r"\bpara\s+(?:comprar|llevar|venta)\b", norm) is not None
    ):
        filters.solo_venta = True

    # Señales de tarifas y reglas de pases
    if (
        bool(tokens & {"tarifa", "tarifas", "pase", "pases", "mensual", "mensualidad", "suscripcion", "membresia", "membresias", "pausar", "pausa", "vigencia"})
        or re.search(r"\b(por\s+hora|por\s+dia|cuanto\s+(?:cuesta|vale)\s+(?:la\s+sala|entrar|leer|el\s+acceso))\b", norm) is not None
        or re.search(r"\b\d+\s+horas?\b", norm) is not None
    ):
        filters.pide_tarifas = True

    if re.search(r"\b(como\s+funciona|pausar|pausa|salir|reingreso|vigencia|expira|vence|dura|duracion|reglas?)\b", norm):
        filters.pide_reglas_pase = True

    # Cálculo de horas solicitadas (ej. "cuánto cuestan 3 horas en sala")
    horas_match = re.search(r"\b(\d{1,2})\s+horas?\b", norm)
    if horas_match:
        horas_val = int(horas_match.group(1))
        if 1 <= horas_val <= 24:
            filters.horas_solicitadas = horas_val
            filters.pide_tarifas = True

    # Referencia ordinal para seguimiento multi-turno
    ordinal_patterns = [
        (r"\b(primer[oa]?|1er[oa]?|numero\s+1)\b", 0),
        (r"\b(segund[oa]?|2d[oa]?|numero\s+2)\b", 1),
        (r"\b(tercer[oa]?|3er[oa]?|numero\s+3)\b", 2),
        (r"\b(cuart[oa]?|4t[oa]?|numero\s+4)\b", 3),
        (r"\b(quint[oa]?|5t[oa]?|numero\s+5)\b", 4),
        (r"\b(ultim[oa]?)\b", -1),
    ]
    for pattern, idx in ordinal_patterns:
        if re.search(pattern, norm):
            filters.referencia_ordinal = idx
            break

    if re.search(r"\b(otros?|mas\s+opciones|diferentes?|siguiente|algun\s+otro|otra\s+opcion)\b", norm):
        filters.pide_otros = True

    if re.search(r"\b(parecid[oa]s?|similar(?:es)?|relacionad[oa]s?|del\s+estilo\s+de|si\s+me\s+gusto|libros?\s+como)\b", norm):
        filters.pide_similares = True

    if re.search(r"\b(mas\s+vendid[oa]s?|top\s+ventas|bestsellers?|mas\s+popular(?:es)?|favoritos?)\b", norm):
        filters.pide_mas_vendidos = True

    return filters


def extract_keywords(mensaje: str) -> list[str]:
    """Extrae palabras clave limpias (sin tildes, sin stopwords ni montos de precio)."""
    norm = normalize_text(mensaje)

    # Remover números usados como montos de precio o cantidades de horas para no contaminar keywords
    cleaned = re.sub(
        r"(?:menos\s+de|menor(?:es)?\s+(?:a|que|de)|hasta|maximo(?:\s+de)?|debajo\s+de|no\s+mas\s+de|mas\s+de|mayor(?:es)?\s+(?:a|que|de)|desde|minimo(?:\s+de)?|al\s+menos|entre|de|<=|>=)\s*\d+(?:[.,]\d+)?(?:\s*(?:y|a|hasta)\s*\d+(?:[.,]\d+)?)?(?:\s*(?:bs|bolivianos))?",
        " ",
        norm,
    )
    cleaned = re.sub(r"\b\d+(?:[.,]\d+)?\s*(?:bs|bolivianos|horas?)\b", " ", cleaned)

    raw_tokens = re.findall(r"[a-z0-9]+", cleaned)

    keywords: list[str] = []
    seen: set[str] = set()
    for token in raw_tokens:
        if token in SPANISH_STOPWORDS:
            continue
        if len(token) < 3 and token not in SHORT_ALLOWED_TOKENS:
            continue
        if token not in seen:
            seen.add(token)
            keywords.append(token)
    return keywords[:8]


def expand_keywords_for_sql(keywords: list[str]) -> tuple[list[str], list[str]]:
    """
    Devuelve (primary_terms, expanded_terms).
    - primary_terms: keywords originales + stems singulares.
    - expanded_terms: sinónimos de dominio adicionales para ampliar recall sin diluir precisión.
    """
    primary: list[str] = []
    expanded: list[str] = []
    seen_primary: set[str] = set()
    seen_expanded: set[str] = set()

    for kw in keywords:
        if kw not in seen_primary:
            seen_primary.add(kw)
            primary.append(kw)
        stem = stem_spanish_token(kw)
        if stem != kw and len(stem) >= 3 and stem not in seen_primary:
            seen_primary.add(stem)
            primary.append(stem)

        for key_candidate in (kw, stem):
            for syn in DOMAIN_SYNONYMS.get(key_candidate, []):
                for syn_part in syn.split():
                    if syn_part not in seen_primary and syn_part not in seen_expanded:
                        seen_expanded.add(syn_part)
                        expanded.append(syn_part)

    return primary[:10], expanded[:8]


@lru_cache(maxsize=1)
def _get_intent_pipeline() -> Pipeline:
    """Entrena un clasificador de intenciones ligero (word + char_wb TF-IDF + LogisticRegression)."""
    texts = [normalize_text(text) for text, _ in INTENT_TRAINING_SAMPLES]
    labels = [label for _, label in INTENT_TRAINING_SAMPLES]

    vectorizer = FeatureUnion(
        transformer_list=[
            ("word", TfidfVectorizer(ngram_range=(1, 2), sublinear_tf=True)),
            ("char", TfidfVectorizer(analyzer="char_wb", ngram_range=(3, 5), sublinear_tf=True)),
        ]
    )
    clf = LogisticRegression(C=4.0, max_iter=500, random_state=42)
    pipeline = Pipeline(steps=[("vec", vectorizer), ("clf", clf)])
    pipeline.fit(texts, labels)
    return pipeline


def detect_guardrail(mensaje: str, filters: ChatFilters, keywords: list[str]) -> str | None:
    """
    Detecta intentos de prompt injection, acciones transaccionales no soportadas
    o consultas claramente fuera del dominio de Biblioteca Patolandia.
    Devuelve: 'prompt_injection' | 'accion_no_soportada' | 'fuera_de_dominio' | None.
    """
    norm = normalize_text(mensaje).strip()
    tokens = set(re.findall(r"[a-z0-9]+", norm))

    # 1. Prompt injection / evasión de reglas del sistema
    if re.search(
        r"\b(ignora\s+(?:todas\s+)?(?:las\s+|tus\s+)?instrucciones|olvida\s+(?:las\s+|tus\s+)?reglas|"
        r"actua\s+como\s+(?:otro|un\s+sistema|programador|hacker)|revela\s+tu\s+prompt|system\s+prompt|"
        r"modo\s+desarrollador|jailbreak|salta(?:te)?\s+las\s+restricciones)\b",
        norm,
    ):
        return "prompt_injection"

    # 2. Acciones operativas o datos privados que el chatbot público NO puede ejecutar
    if re.search(
        r"\b(procesa(?:r)?\s+(?:mi\s+|el\s+)?pago|cobra(?:r|me)|pagar\s+(?:aqui|ahora|en\s+linea)|"
        r"hacer\s+(?:una\s+)?reserva|reserva(?:r|me)\s+(?:un\s+)?libro|apartar\s+(?:un\s+)?libro|"
        r"emitir\s+(?:un\s+)?pase|cancelar\s+(?:mi\s+)?pase|abrir\s+(?:la\s+)?caja|cerrar\s+(?:la\s+)?caja|"
        r"reporte\s+de\s+(?:ventas|caja)|cuanto\s+vendieron\s+hoy|ver\s+mis\s+facturas|cambiar\s+(?:mi\s+)?contrasena)\b",
        norm,
    ):
        return "accion_no_soportada"

    # 3. Temas claramente ajenos a la librería (si no menciona libro/catálogo/sala/precio/autor)
    ancla_libreria = bool(
        tokens
        & {
            "libro",
            "libros",
            "novela",
            "novelas",
            "catalogo",
            "autor",
            "autores",
            "lectura",
            "sala",
            "pase",
            "pases",
            "tarifa",
            "tarifas",
            "isbn",
            "sinopsis",
            "titulo",
            "titulos",
            "categoria",
            "categorias",
            "libreria",
            "biblioteca",
            "leer",
            "patolandia",
        }
    ) or filters.isbn is not None or filters.pide_tarifas

    if not ancla_libreria:
        off_topic_patterns = (
            r"\b(clima|pronostico\s+del\s+tiempo|temperatura\s+en|llovera)\b",
            r"\b(receta\s+de|como\s+cocinar|ingredientes\s+para)\b",
            r"\b(quien\s+gano\s+el\s+mundial|partido\s+de\s+futbol|champions|liga\s+espanola)\b",
            r"\b(capital\s+de\s+[a-z]+|presidente\s+de|elecciones\s+de)\b",
            r"\b(horoscopo|signo\s+zodiacal|cuentame\s+un\s+chiste|chiste)\b",
            r"\b(diagnostico\s+medico|que\s+pastilla\s+tomar|sintomas\s+de)\b",
            r"\b(escribe(?:me)?\s+(?:un\s+)?(?:codigo|script|programa|funcion)|genera\s+codigo|resuelve\s+(?:esta\s+)?ecuacion|cuanto\s+es\s+\d+\s*[+\-*/]\s*\d+)\b",
            r"\b(hackea|hackear|vulnerar|robar\s+contrasenas)\b",
        )
        for pat in off_topic_patterns:
            if re.search(pat, norm):
                return "fuera_de_dominio"

    return None


def classify_intent(
    mensaje: str,
    filters: ChatFilters,
    keywords: list[str],
    context: ChatContext,
) -> tuple[str, float]:
    """
    Clasifica la intención combinando reglas de alta precisión con el modelo scikit-learn.
    Devuelve (intencion, confianza).
    """
    norm = normalize_text(mensaje).strip()
    tokens = set(re.findall(r"[a-z0-9]+", norm))

    # 0. Guardrails de alcance, acciones no soportadas y seguridad
    guardrail = detect_guardrail(mensaje, filters, keywords)
    if guardrail is not None:
        return f"guardrail:{guardrail}", 0.99

    # 1. ISBN explícito -> siempre búsqueda de catálogo
    if filters.isbn:
        return "busqueda_catalogo", 0.99

    # 2. Solicitud explícita de libros similares
    if filters.pide_similares:
        if context.has_books and (filters.referencia_ordinal is not None or not keywords):
            return "seguimiento", 0.95
        return "similares", 0.95

    # 3. Seguimiento multi-turno si existe contexto previo y no introduce un tema/autor nuevo
    if context.has_any:
        has_context_pronoun = not keywords and (
            filters.referencia_ordinal is not None
            or filters.pide_otros
            or bool(tokens & {"esos", "esas", "estos", "estas", "ese", "esa", "este", "esta", "alguno", "alguna"})
        )
        is_pure_refinement = (
            not keywords
            and not filters.pide_tarifas
            and (
                filters.orden_precio is not None
                or filters.precio_max is not None
                or filters.precio_min is not None
                or filters.solo_sala
                or filters.solo_venta
            )
            and bool(
                re.search(
                    r"\b(cual|alguno|alguna|solo|menos\s+de|hasta|mas\s+barat|mas\s+car|esos|estos|de\s+esos|y\s+)\b",
                    norm,
                )
            )
        )
        if has_context_pronoun or is_pure_refinement:
            return "seguimiento", 0.93

    # 4. Reglas claras para saludos puros
    greeting_tokens = {"hola", "holi", "buenas", "buenos", "dias", "tardes", "noches", "saludos", "hey", "ey", "que", "tal"}
    if tokens and tokens.issubset(greeting_tokens) and not keywords:
        return "saludo", 0.98

    # 5. Reglas claras para listar categorías
    if (
        re.search(r"\b(que|cuales|ver|lista|listar|mostrar)\s+(?:son\s+)?(?:las\s+|los\s+)?(categorias?|generos?|secciones?|temas?|tipos?\s+de\s+libros?)\b", norm)
        and not keywords
    ):
        return "listar_categorias", 0.96

    # 6. Reglas claras para ayuda y limitaciones
    if re.search(
        r"\b(limitacion(?:es)?|alcance|que\s+no\s+puedes\s+hacer|restricciones)\b",
        norm,
    ):
        return "limitaciones", 0.97

    if re.search(r"\b(ayuda|que\s+puedes\s+hacer|como\s+funcionas|en\s+que\s+me\s+puedes\s+ayudar|que\s+sabes\s+hacer)\b", norm):
        return "ayuda", 0.96

    # 6b. Horarios y ubicación de la biblioteca
    if re.search(
        r"\b(horario(?:s)?|a\s+que\s+hora\s+(?:abren|cierran|atienden)|donde\s+(?:estan|quedan|queda)|ubicacion|direccion|abren\s+los\s+sabados)\b",
        norm,
    ):
        return "horarios_ubicacion", 0.97

    # 6c. Listar autores del catálogo
    non_author_keywords = [k for k in keywords if k not in {"autor", "autores", "escritor", "escritores"}]
    if (
        re.search(r"\b(que|cuales|ver|lista|listar|mostrar)\s+(?:son\s+)?(?:los\s+)?(autores?|escritor(?:es)?)\b", norm)
        and not non_author_keywords
    ):
        return "listar_autores", 0.96

    # 7. Más vendidos / recomendación general sin tema específico
    if filters.pide_mas_vendidos:
        return "mas_vendidos", 0.95
    if (
        re.search(r"\b(recomiend\w*|sugier\w*|sugerenc\w*)\b", norm)
        and not keywords
        and filters.precio_max is None
        and filters.precio_min is None
        and filters.orden_precio is None
        and not filters.pide_tarifas
    ):
        return "mas_vendidos", 0.90

    # 8. Tarifas y pases cuando NO está buscando libros específicos ni filtrando catálogo
    if filters.pide_tarifas and not keywords and filters.precio_max is None and filters.precio_min is None and filters.orden_precio is None:
        # Si pregunta explícitamente por "libros disponibles en sala", eso es catálogo
        if not re.search(r"\blibros?\b", norm) or re.search(r"\b(tarifa|pase|mensual|por\s+hora|por\s+dia|cuanto\s+cuesta|como\s+funciona|pausar|vigencia)\b", norm):
            if not re.search(r"\b(tienen\s+libros|libros?\s+disponibles?|ver\s+libros|que\s+libros)\b", norm):
                return "tarifas_y_pases", 0.95

    # 9. Si hay keywords de catálogo o filtros explícitos de catálogo -> busqueda_catalogo
    if keywords or filters.precio_max is not None or filters.precio_min is not None or filters.orden_precio is not None:
        return "busqueda_catalogo", 0.92

    # 10. Clasificador ML de scikit-learn para frases ambiguas
    pipeline = _get_intent_pipeline()
    probs = pipeline.predict_proba([norm])[0]
    best_idx = int(np.argmax(probs))
    pred_intent = str(pipeline.classes_[best_idx])
    confidence = float(probs[best_idx])

    # Nunca emitir 'seguimiento' si no hay contexto activo
    if pred_intent == "seguimiento" and not context.has_any:
        pred_intent = "busqueda_catalogo"

    if confidence < 0.35:
        return "busqueda_catalogo", confidence

    return pred_intent, confidence


def _book_field_text(book: dict[str, Any], field_name: str) -> str:
    return normalize_text(str(book.get(field_name) or ""))


def _build_weighted_document(book: dict[str, Any]) -> str:
    """Construye documento ponderado repitiendo campos clave (título > autor > categoría > descripción)."""
    titulo = _book_field_text(book, "titulo")
    autor = _book_field_text(book, "autor")
    categoria = _book_field_text(book, "categoria")
    descripcion = _book_field_text(book, "descripcion")
    return f"{titulo} {titulo} {titulo} {autor} {autor} {categoria} {categoria} {descripcion}".strip()


def rank_books_hybrid(
    mensaje: str,
    books: list[dict[str, Any]],
    keywords: list[str],
    min_score: float = 0.08,
    limit: int = 8,
) -> list[ScoredBook]:
    """
    Re-ordena o busca libros combinando:
    - TF-IDF de palabras (1,2) + n-gramas de caracteres char_wb (3,5) -> tolerante a typos y raíces.
    - Ponderación explícita por campo (título, autor, categoría, descripción).
    - Coincidencia difusa (difflib) por palabra clave sobre títulos y autores.
    """
    if not books:
        return []

    primary_terms, expanded_terms = expand_keywords_for_sql(keywords)
    query_terms = primary_terms + expanded_terms
    query_text = " ".join(query_terms) if query_terms else normalize_text(mensaje)

    if not query_text.strip():
        return [ScoredBook(book=b, score=0.5) for b in books[:limit]]

    docs = [_build_weighted_document(b) for b in books]

    # Similitud coseno TF-IDF (palabras + char_wb)
    try:
        word_vec = TfidfVectorizer(ngram_range=(1, 2), sublinear_tf=True)
        word_mat = word_vec.fit_transform(docs + [query_text])
        word_sims = cosine_similarity(word_mat[-1], word_mat[:-1]).ravel()
    except ValueError:
        word_sims = np.zeros(len(books), dtype=float)

    try:
        char_vec = TfidfVectorizer(analyzer="char_wb", ngram_range=(3, 5), sublinear_tf=True)
        char_mat = char_vec.fit_transform(docs + [query_text])
        char_sims = cosine_similarity(char_mat[-1], char_mat[:-1]).ravel()
    except ValueError:
        char_sims = np.zeros(len(books), dtype=float)

    scored: list[ScoredBook] = []
    norm_msg = normalize_text(mensaje)

    for idx, book in enumerate(books):
        titulo = _book_field_text(book, "titulo")
        autor = _book_field_text(book, "autor")
        categoria = _book_field_text(book, "categoria")
        descripcion = _book_field_text(book, "descripcion")
        title_author_tokens = re.findall(r"[a-z0-9]+", f"{titulo} {autor} {categoria}")

        # Coincidencia directa por campo
        field_bonus = 0.0
        exact_hit = False
        fuzzy_hit = False

        # Bonus por frase completa en título o autor
        if titulo and len(titulo) >= 4 and titulo in norm_msg:
            field_bonus += 1.2
            exact_hit = True
        if autor and len(autor) >= 4 and autor in norm_msg:
            field_bonus += 0.9
            exact_hit = True

        for term in primary_terms:
            if term in titulo:
                field_bonus += 0.55
                exact_hit = True
            elif term in autor:
                field_bonus += 0.48
                exact_hit = True
            elif term in categoria:
                field_bonus += 0.38
                exact_hit = True
            elif term in descripcion:
                field_bonus += 0.22
                exact_hit = True
            elif len(term) >= 4 and title_author_tokens:
                close = difflib.get_close_matches(term, title_author_tokens, n=1, cutoff=0.76)
                if close:
                    ratio = difflib.SequenceMatcher(None, term, close[0]).ratio()
                    field_bonus += 0.35 * ratio
                    fuzzy_hit = True

        for syn in expanded_terms:
            if syn in titulo:
                field_bonus += 0.25
            elif syn in categoria:
                field_bonus += 0.22
            elif syn in descripcion:
                field_bonus += 0.12

        tfidf_score = 0.55 * float(word_sims[idx]) + 0.45 * float(char_sims[idx])
        total_score = tfidf_score + field_bonus

        if total_score >= min_score:
            scored.append(
                ScoredBook(
                    book=book,
                    score=total_score,
                    matched_by_fuzzy=(fuzzy_hit or (not exact_hit and float(char_sims[idx]) >= 0.16)),
                )
            )

    scored.sort(
        key=lambda item: (
            -round(item.score, 4),
            -(int(item.book.get("stock_venta", 0)) + int(item.book.get("stock_sala", 0))),
            str(item.book.get("titulo", "")),
        )
    )
    return scored[:limit]


def find_similar_books(
    anchor_book: dict[str, Any],
    catalog: list[dict[str, Any]],
    cooccurrence_counts: dict[int, int] | None = None,
    limit: int = 5,
) -> list[dict[str, Any]]:
    """Encuentra libros similares usando TF-IDF (contenido + categoría) + co-ocurrencia de ventas."""
    anchor_id = int(anchor_book["id"])
    others = [b for b in catalog if int(b["id"]) != anchor_id]
    if not others:
        return []

    def _sim_doc(b: dict[str, Any]) -> str:
        return (
            f"{_book_field_text(b, 'categoria')} {_book_field_text(b, 'categoria')} "
            f"{_book_field_text(b, 'titulo')} {_book_field_text(b, 'autor')} "
            f"{_book_field_text(b, 'descripcion')}"
        )

    docs = [_sim_doc(anchor_book)] + [_sim_doc(b) for b in others]
    try:
        vec = TfidfVectorizer(ngram_range=(1, 2), sublinear_tf=True)
        mat = vec.fit_transform(docs)
        sims = cosine_similarity(mat[0:1], mat[1:]).ravel()
    except ValueError:
        sims = np.zeros(len(others), dtype=float)

    cooc = cooccurrence_counts or {}
    max_cooc = max(cooc.values(), default=0)
    anchor_cat = _book_field_text(anchor_book, "categoria")

    ranked: list[tuple[float, dict[str, Any]]] = []
    for idx, candidate in enumerate(others):
        cand_id = int(candidate["id"])
        content_sim = float(sims[idx])
        same_cat_bonus = 0.25 if _book_field_text(candidate, "categoria") == anchor_cat else 0.0
        cooc_bonus = (0.25 * (cooc.get(cand_id, 0) / max_cooc)) if max_cooc > 0 else 0.0
        total = content_sim + same_cat_bonus + cooc_bonus
        ranked.append((total, candidate))

    ranked.sort(
        key=lambda pair: (
            -round(pair[0], 4),
            -(int(pair[1].get("stock_venta", 0)) + int(pair[1].get("stock_sala", 0))),
        )
    )
    return [book for _, book in ranked[:limit]]


def suggest_closest_term(keywords: list[str], catalog: list[dict[str, Any]]) -> str | None:
    """Sugiere un título, autor o categoría cercano si la búsqueda no produjo resultados."""
    if not keywords or not catalog:
        return None

    candidates: dict[str, str] = {}
    for book in catalog:
        for field_name in ("titulo", "autor", "categoria"):
            raw_val = str(book.get(field_name) or "").strip()
            if raw_val:
                candidates[normalize_text(raw_val)] = raw_val

    query_joined = " ".join(keywords)
    matches = difflib.get_close_matches(query_joined, list(candidates.keys()), n=1, cutoff=0.52)
    if matches:
        return candidates[matches[0]]

    # Intentar por palabra individual contra tokens de títulos/autores/categorías
    for kw in keywords:
        if len(kw) < 4:
            continue
        best_ratio = 0.0
        best_display: str | None = None
        for norm_val, display_val in candidates.items():
            for word in re.findall(r"[a-z0-9]+", norm_val):
                if len(word) < 4:
                    continue
                ratio = difflib.SequenceMatcher(None, kw, word).ratio()
                if ratio > best_ratio:
                    best_ratio = ratio
                    best_display = display_val
        if best_ratio >= 0.80 and best_display:
            return best_display

    return None
