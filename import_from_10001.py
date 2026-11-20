from datetime import datetime
import csv
import oracledb

USERNAME = "system"
PASSWORD = "27082007"
DSN = "localhost:1521/orcl"

print("Connecting to Oracle Database...")
conn = oracledb.connect(user=USERNAME, password=PASSWORD, dsn=DSN)
cursor = conn.cursor()

csv_file = "NGES_HIS_IPD_BILL_ITEM.csv"
batch_size = 1000
start_row = 10001
batch = []


def parse_oracle_date(val):
  if not val or val.strip() == '':
    return None
  val = val.strip()
  try:
    # Format: DD-MM-YYYY HH:MM:SS.fffffffff AM/PM
    parts = val.split('.')
    date_part = parts[0]  # DD-MM-YYYY HH:MM:SS
    am_pm = val.split()[-1]  # AM or PM
    dt = datetime.strptime(f'{date_part} {am_pm}', '%d-%m-%Y %I:%M:%S %p')
    return dt.strftime('%Y-%m-%d %H:%M:%S')
  except Exception:
    try:
      dt = datetime.strptime(val[:19], '%Y-%m-%d %H:%M:%S')
      return dt.strftime('%Y-%m-%d %H:%M:%S')
    except Exception:
      return val


print(f'Starting import from row {start_row} of {csv_file}...')

try:
  with open(csv_file, 'r', encoding='utf-8', errors='replace') as f:
    reader = csv.reader(f)
    header = next(reader)  # Skip header row

    current_row = 1
    for row in reader:
      if current_row < start_row - 1:
        current_row += 1
        continue

      batch.append(row)
      current_row += 1

      if len(batch) >= batch_size:
        sql = """
                    INSERT INTO NGES_HIS_IPD_BILL_ITEM (
                        NR, PID, ENCOUNTER_NR, BILL_NO, BILL_DATE, BILL_BY,
                        RECEIPT_NO, RECEIPT_DATE, RECEIPT_BY, HEADER, AMOUNT, DISCOUNT,
                        PAYBLE_AMOUNT, COMPANY_PERCENT, COMPANY_PAYBLE_AMOUNT,
                        PATIENT_PERCENT, PATIENT_PAYBLE_AMOUNT, PACK_AMT,
                        DISCOUNT_SOURCE, DISCOUNT_CATEGORY, ITEM_LIST, NO,
                        CANCELBILL_COUNT, MODIFYBILL_COUNT, CANCELRECEIPT_COUNT,
                        APPROVE_BY, STATUS, HISTORY, MODIFY_ID, MODIFY_TIME,
                        CREATE_ID, CREATE_TIME, LOCATION_NR, COUNTER_NR, REMARK
                    ) VALUES (
                        :1, :2, :3, :4, TO_TIMESTAMP(:5, 'YYYY-MM-DD HH24:MI:SS'), :6,
                        :7, TO_TIMESTAMP(:8, 'YYYY-MM-DD HH24:MI:SS'), :9, :10, :11, :12,
                        :13, :14, :15,
                        :16, :17, :18,
                        :19, :20, :21, :22,
                        :23, :24, :25,
                        :26, :27, :28, :29, TO_TIMESTAMP(:30, 'YYYY-MM-DD HH24:MI:SS'),
                        :31, TO_TIMESTAMP(:32, 'YYYY-MM-DD HH24:MI:SS'), :33, :34, :35
                    )
                """

        formatted_batch = []
        for r in batch:
          while len(r) < 35:
            r.append(None)

          row_35 = []
          for idx, val in enumerate(r[:35]):
            if val == '' or val is None:
              row_35.append(None)
            elif idx in [4, 7, 29, 31]:  # Date columns
              row_35.append(parse_oracle_date(val))
            else:
              row_35.append(val)
          formatted_batch.append(row_35)

        cursor.executemany(sql, formatted_batch)
        conn.commit()
        print(f'Imported up to row {current_row}...')
        batch = []

    # Insert remaining rows in the final batch
    if batch:
      formatted_batch = []
      for r in batch:
        while len(r) < 35:
          r.append(None)
        row_35 = []
        for idx, val in enumerate(r[:35]):
          if val == '' or val is None:
            row_35.append(None)
          elif idx in [4, 7, 29, 31]:
            row_35.append(parse_oracle_date(val))
          else:
            row_35.append(val)
        formatted_batch.append(row_35)

      cursor.executemany(sql, formatted_batch)
      conn.commit()
      print(
          f'Successfully finished importing remaining rows up to row'
          f' {current_row}!'
      )

except Exception as e:
  print(f'Error during import: {e}')
  conn.rollback()
finally:
  cursor.close()
  conn.close()