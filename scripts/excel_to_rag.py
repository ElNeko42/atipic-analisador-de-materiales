#!/usr/bin/env python3
"""
Script para convertir archivos Excel (.xls, .xlsx) a texto estructurado,
optimizado para sistemas RAG.

Cada registro se convierte en un bloque de texto claramente delimitado
que el text splitter puede procesar sin romper la información.

Uso:
    python excel_to_rag.py input.xlsx output.txt
"""

import sys
import os

try:
    import pandas as pd
except ImportError:
    print("Error: pandas no está instalado. Ejecuta: pip install pandas openpyxl xlrd", file=sys.stderr)
    sys.exit(1)


def clean_value(val):
    """Limpia un valor: convierte NaN a None, filtra fórmulas, etc."""
    if pd.isna(val):
        return None
    if isinstance(val, (int, float)):
        if pd.isna(val):
            return None
        if isinstance(val, float) and val.is_integer():
            return int(val)
        return val

    str_val = str(val).strip()

    if str_val.startswith('='):
        return None
    if not str_val:
        return None

    return str_val


def detect_header_row(df, max_rows=5):
    """Detecta cuál es la fila de cabecera."""
    best_row = 0
    best_score = 0

    for i in range(min(max_rows, len(df))):
        row = df.iloc[i]
        non_empty = [str(v).strip() for v in row if pd.notna(v) and str(v).strip()]
        score = len(set(non_empty))

        if all(len(str(v)) < 50 for v in non_empty):
            score += 2

        if score > best_score:
            best_score = score
            best_row = i

    return best_row


def record_to_text(record: dict, sheet_name: str, row_num: int) -> str:
    """
    Convierte un registro a un bloque de texto estructurado.

    Formato:
    ═══════════════════════════════════════
    [HOJA: LINUX] [FILA: 2]
    ───────────────────────────────────────
    CLIENTE: Vilatec
    FUNCIÓN: TimeGes
    IP: 217.154.5.64
    DOMINIO: app.timeges.com
    SO: AlmaLinux 9.7
    USER: root
    PASS: mBiVcm6w
    PUERTO SSH: 2244
    ═══════════════════════════════════════
    """
    lines = []
    lines.append("═" * 50)
    lines.append(f"[HOJA: {sheet_name}] [FILA: {row_num}]")
    lines.append("─" * 50)

    for key, value in record.items():
        if value is not None:
            lines.append(f"{key}: {value}")

    lines.append("═" * 50)
    lines.append("")  # Línea en blanco para separar registros

    return "\n".join(lines)


def sheet_to_records(df, sheet_name: str) -> list:
    """Convierte un DataFrame a una lista de tuplas (record_dict, row_number)."""
    if df.empty:
        return []

    header_row = detect_header_row(df)

    if header_row > 0:
        df = df.iloc[header_row:].reset_index(drop=True)

    # Primera fila como cabecera
    headers = [str(h).strip() if pd.notna(h) and str(h).strip() else f"COLUMNA_{i}"
               for i, h in enumerate(df.iloc[0])]

    # Hacer únicos los headers duplicados
    seen = {}
    unique_headers = []
    for h in headers:
        if h in seen:
            seen[h] += 1
            unique_headers.append(f"{h}_{seen[h]}")
        else:
            seen[h] = 0
            unique_headers.append(h)

    records = []

    for idx in range(1, len(df)):
        row = df.iloc[idx]

        # Saltar filas completamente vacías
        if all(pd.isna(v) or str(v).strip() == '' for v in row):
            continue

        record = {}
        has_data = False

        for col_idx, header in enumerate(unique_headers):
            if col_idx < len(row):
                value = clean_value(row.iloc[col_idx])
                if value is not None:
                    record[header] = value
                    has_data = True

        if has_data:
            original_row = idx + header_row + 1
            records.append((record, original_row))

    return records


def convert_excel_to_rag_text(input_path: str, output_path: str) -> dict:
    """
    Convierte un archivo Excel a texto estructurado optimizado para RAG.
    """
    if not os.path.exists(input_path):
        raise FileNotFoundError(f"El archivo de entrada no existe: {input_path}")

    _, ext = os.path.splitext(input_path)
    ext = ext.lower()

    if ext == '.xls':
        engine = 'xlrd'
    elif ext in ['.xlsx', '.xlsm']:
        engine = 'openpyxl'
    else:
        raise ValueError(f"Extensión no soportada: {ext}")

    # Para archivos xlsx/xlsm, intentar leer los valores calculados en lugar de fórmulas
    try:
        if engine == 'openpyxl':
            from openpyxl import load_workbook
            wb = load_workbook(input_path, data_only=True)
            excel_file = pd.ExcelFile(input_path, engine=engine)
            sheet_names = excel_file.sheet_names

            def read_sheet_with_values(sheet_name):
                ws = wb[sheet_name]
                data = []
                for row in ws.iter_rows(values_only=True):
                    data.append(list(row))
                return pd.DataFrame(data)
        else:
            excel_file = pd.ExcelFile(input_path, engine=engine)
            sheet_names = excel_file.sheet_names
            read_sheet_with_values = None

    except Exception as e:
        raise Exception(f"Error al abrir el archivo Excel: {e}")

    if not sheet_names:
        raise ValueError("El archivo Excel no contiene hojas")

    all_text_blocks = []
    total_records = 0
    processed_sheets = []

    all_text_blocks.append(f"DOCUMENTO: {os.path.basename(input_path)}")
    all_text_blocks.append(f"HOJAS DISPONIBLES: {', '.join(sheet_names)}")
    all_text_blocks.append("=" * 50)
    all_text_blocks.append("")

    for sheet_name in sheet_names:
        try:
            if read_sheet_with_values:
                df = read_sheet_with_values(sheet_name)
            else:
                df = pd.read_excel(excel_file, sheet_name=sheet_name, header=None)

            if df.empty:
                print(f"Advertencia: Hoja '{sheet_name}' está vacía, saltando...", file=sys.stderr)
                continue

            records = sheet_to_records(df, sheet_name)

            if records:
                processed_sheets.append(sheet_name)

                # Añadir separador de sección para la hoja
                all_text_blocks.append("")
                all_text_blocks.append(f"{'#' * 50}")
                all_text_blocks.append(f"# SECCIÓN: {sheet_name}")
                all_text_blocks.append(f"# Total registros en esta hoja: {len(records)}")
                all_text_blocks.append(f"{'#' * 50}")
                all_text_blocks.append("")

                for record, row_num in records:
                    text_block = record_to_text(record, sheet_name, row_num)
                    all_text_blocks.append(text_block)
                    total_records += 1

                print(f"Hoja '{sheet_name}': {len(records)} registros", file=sys.stderr)

        except Exception as e:
            print(f"Advertencia: No se pudo procesar la hoja '{sheet_name}': {e}", file=sys.stderr)
            continue

    if engine == 'openpyxl':
        wb.close()

    if total_records == 0:
        raise ValueError("No se pudo extraer datos de ninguna hoja")

    output_text = "\n".join(all_text_blocks)

    with open(output_path, 'w', encoding='utf-8') as f:
        f.write(output_text)

    print(f"\nConversión exitosa:", file=sys.stderr)
    print(f"  - Hojas procesadas: {len(processed_sheets)}", file=sys.stderr)
    print(f"  - Total registros: {total_records}", file=sys.stderr)

    return {
        "sheets": processed_sheets,
        "total_records": total_records
    }


def main():
    if len(sys.argv) < 3:
        print("Uso: python excel_to_rag.py <archivo_entrada.xlsx> <archivo_salida.txt>", file=sys.stderr)
        sys.exit(1)

    input_file = sys.argv[1]
    output_file = sys.argv[2]

    try:
        convert_excel_to_rag_text(input_file, output_file)
        sys.exit(0)
    except FileNotFoundError as e:
        print(f"Error: {e}", file=sys.stderr)
        sys.exit(1)
    except ValueError as e:
        print(f"Error de validación: {e}", file=sys.stderr)
        sys.exit(1)
    except Exception as e:
        print(f"Error inesperado: {e}", file=sys.stderr)
        sys.exit(1)


if __name__ == '__main__':
    main()
