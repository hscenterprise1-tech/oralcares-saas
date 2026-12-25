/** A patient as the clinic's patient search returns them (`clinic.patients.search`): enough to recognise and pick. */
export interface PatientHit {
  id: number;
  uhid: string | null;
  name: string;
  /** Null for a member who may not see contact details; then only `phone_last_digits` is sent. */
  phone: string | null;
  phone_last_digits?: string | null;
  gender: string | null;
  age: number | null;
}
