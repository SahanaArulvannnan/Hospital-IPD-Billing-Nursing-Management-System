import csv

input_file = r"C:\wamp64\www\my_project\NGES_HIS_IPD_BILL_ITEM.csv"
output_file = r"C:\wamp64\www\my_project\NGES_HIS_IPD_BILL_ITEM_clean.csv"

print("Cleaning CSV file...")
with open(input_file, "r", encoding="cp1252", errors="replace") as f_in, \
     open(output_file, "w", encoding="utf-8", newline="") as f_out:
    reader = csv.reader(f_in)
    writer = csv.writer(f_out)
    for row in reader:
        writer.writerow(row)

print("Done! Cleaned file saved as NGES_HIS_IPD_BILL_ITEM_clean.csv")