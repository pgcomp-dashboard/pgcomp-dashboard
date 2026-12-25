import { Button } from "@/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Switch } from "@/components/ui/switch";
import { NationalitySelect } from '@/features/users/components/NationalitySelect';
import { BRAZIL } from '@/features/users/nationalities';
import { Area, Course } from "@/types/academic";
import { ApiError } from "@/types/common";
import { Student } from "@/types/user";
import { useEffect, useState } from "react";

interface StudentDialogsProps {
  openAdd: boolean;
  setOpenAdd: (open: boolean) => void;
  openEdit: boolean;
  setOpenEdit: (open: boolean) => void;
  openDelete: boolean;
  setOpenDelete: (open: boolean) => void;
  selectedStudent: Student | null;
  areas: Area[];
  courses: Course[];
  onCreate: (student: Omit<Student, "id">) => Promise<void>;
  onUpdate: (id: number, student: Omit<Student, "id">) => Promise<void>;
  onDelete: (id: number) => void;
  createError?: unknown;
  updateError?: unknown;
}

const initialStudent: Omit<Student, "id"> = {
  name: "",
  nationality: BRAZIL,
  email: "",
  secondary_email: "",
  registration: 0,
  type: "student",
  area_id: 0,
  course_id: 0,
  lattes_url: "",
  defended_at: "",
  is_protected: false,
  is_approved: false,
  is_external: false,
};

export function StudentDialogs({
  openAdd,
  setOpenAdd,
  openEdit,
  setOpenEdit,
  openDelete,
  setOpenDelete,
  selectedStudent,
  areas,
  courses,
  onCreate,
  onUpdate,
  onDelete,
  createError,
  updateError,
}: StudentDialogsProps) {
  const [newStudent, setNewStudent] =
    useState<Omit<Student, "id">>(initialStudent);
  const [editStudent, setEditStudent] = useState<Student | null>(null);

  useEffect(() => {
    if (openEdit && selectedStudent) {
      setEditStudent({ ...selectedStudent, nationality: selectedStudent.nationality || undefined });
    }
  }, [ openEdit, selectedStudent ]);

  const validate = (s: Omit<Student, "id"> | Student) => {
    if (!s.name.trim() || !s.registration || !s.course_id || !s.area_id) {
      alert(
        "Preencha todos os campos obrigatórios: Nome, Matrícula, Curso e Área.",
      );
      return false;
    }
    if (!s.email?.trim()) {
      alert("O email é obrigatório.");
      return false;
    }
    if (!/^\S+@\S+\.\S+$/.test(s.email.trim())) {
      alert("Informe um email válido.");
      return false;
    }
    if (!s.email.trim().toLowerCase().endsWith("@ufba.br")) {
      alert("O email principal do discente deve ser @ufba.br.");
      return false;
    }
    if (!s.secondary_email?.trim() || !/^\S+@\S+\.\S+$/.test(s.secondary_email.trim())) {
      alert("Informe um email alternativo válido.");
      return false;
    }
    if (s.email.trim().toLowerCase() === s.secondary_email.trim().toLowerCase()) {
      alert("O email alternativo deve ser diferente do email principal.");
      return false;
    }
    return true;
  };

  const createErrorMessages = getApiErrorMessages(createError);
  const updateErrorMessages = getApiErrorMessages(updateError);

  return (
    <>
      {/* Add Dialog */}
      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent className="max-h-[90dvh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>Novo estudante</DialogTitle>
            <DialogDescription>
              Preencha os dados do estudante
            </DialogDescription>
          </DialogHeader>
          <StudentForm
            student={newStudent}
            setStudent={setNewStudent}
            areas={areas}
            courses={courses}
            errorMessages={createErrorMessages}
          />
          <DialogFooter>
            <Button
              variant="outline"
              onClick={() => {
                setOpenAdd(false);
                setNewStudent(initialStudent);
              }}
            >
              Cancelar
            </Button>
            <Button
              onClick={async () => {
                if (validate(newStudent)) {
                  await onCreate(newStudent);
                  setOpenAdd(false);
                  setNewStudent(initialStudent);
                }
              }}
            >
              Adicionar
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Edit Dialog */}
      <Dialog open={openEdit} onOpenChange={setOpenEdit}>
        <DialogContent className="max-h-[90dvh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>Editar estudante</DialogTitle>
            <DialogDescription>Altere os dados do estudante</DialogDescription>
          </DialogHeader>
          {editStudent && (
            <StudentForm
              student={editStudent}
              setStudent={setEditStudent as any}
              areas={areas}
              courses={courses}
              errorMessages={updateErrorMessages}
            />
          )}
          <DialogFooter>
            <Button variant="outline" onClick={() => setOpenEdit(false)}>
              Cancelar
            </Button>
            <Button
              onClick={async () => {
                if (editStudent && validate(editStudent)) {
                  await onUpdate(editStudent.id, editStudent);
                  setOpenEdit(false);
                }
              }}
            >
              Salvar
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Delete Dialog */}
      <Dialog open={openDelete} onOpenChange={setOpenDelete}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Confirmar exclusão</DialogTitle>
            <DialogDescription>
              Tem certeza que deseja excluir o estudante{" "}
              <strong>{selectedStudent?.name}</strong>? Esta ação não pode ser
              desfeita.
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setOpenDelete(false)}>
              Cancelar
            </Button>
            <Button
              variant="destructive"
              onClick={() => {
                if (selectedStudent) {
                  onDelete(selectedStudent.id);
                  setOpenDelete(false);
                }
              }}
            >
              Excluir
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}

function StudentForm({
  student,
  setStudent,
  areas,
  courses,
  errorMessages,
}: {
  student: any;
  setStudent: any;
  areas: Area[];
  courses: Course[];
  errorMessages: string[];
}) {
  const registrationError = errorMessages.find((message) =>
    /matr[ií]cula|registration|unique/i.test(message),
  );

  return (
    <div className="grid gap-4 py-4">
      {errorMessages.length > 0 && (
        <div
          className="rounded-md border border-destructive/50 bg-destructive/10 p-3 text-sm text-destructive"
          role="alert"
        >
          {errorMessages.map((message, index) => (
            <p key={`${message}-${index}`}>{message}</p>
          ))}
        </div>
      )}
      <div className="grid gap-2">
        <Label>Nome</Label>
        <Input
          value={student.name}
          onChange={(e) => setStudent({ ...student, name: e.target.value })}
        />
      </div>
      <div className="grid gap-2">
        <Label>Email principal (UFBA / login)</Label>
        <Input
          type="email"
          value={student.email ?? ""}
          onChange={(e) => setStudent({ ...student, email: e.target.value })}
          placeholder="nome@ufba.br"
        />
      </div>
      <div className="grid gap-2">
        <Label>Email alternativo</Label>
        <Input
          type="email"
          value={student.secondary_email ?? ""}
          onChange={(e) =>
            setStudent({ ...student, secondary_email: e.target.value })
          }
          placeholder="nome@email.com"
        />
      </div>
      <div className="grid gap-2">
        <Label htmlFor="admin-student-nationality">Nacionalidade</Label>
        <NationalitySelect
          id="admin-student-nationality"
          value={student.nationality}
          onChange={(nationality) => setStudent({ ...student, nationality })}
        />
      </div>
      <div className="flex items-center justify-between rounded-md border p-3">
        <div className="space-y-0.5">
          <Label htmlFor="student-is-external">Usuário externo ao PGCOMP</Label>
          <p className="text-sm text-muted-foreground">
            Identifica estudantes que não pertencem ao programa.
          </p>
        </div>
        <Switch
          id="student-is-external"
          checked={student.is_external ?? false}
          onCheckedChange={(checked) =>
            setStudent({ ...student, is_external: checked })
          }
        />
      </div>
      <div className="grid grid-cols-2 gap-4">
        <div className="flex flex-col gap-2">
          <Label>Curso</Label>
          <Select
            value={String(student.course_id)}
            onValueChange={(v) =>
              setStudent({ ...student, course_id: Number(v) })
            }
          >
            <SelectTrigger>
              <SelectValue placeholder="Selecione" />
            </SelectTrigger>
            <SelectContent>
              {courses.map((c) => (
                <SelectItem key={c.id} value={String(c.id)}>
                  {c.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className="flex flex-col gap-2">
          <Label>Área</Label>
          <Select
            value={String(student.area_id)}
            onValueChange={(v) =>
              setStudent({ ...student, area_id: Number(v) })
            }
          >
            <SelectTrigger>
              <SelectValue placeholder="Selecione" />
            </SelectTrigger>
            <SelectContent>
              {areas.map((a) => (
                <SelectItem key={a.id} value={String(a.id)}>
                  {a.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      </div>
      <div className="grid gap-2">
        <Label>URL do Lattes</Label>
        <Input
          value={student.lattes_url ?? ""}
          onChange={(e) =>
            setStudent({ ...student, lattes_url: e.target.value })
          }
        />
      </div>
      <div className="grid grid-cols-2 gap-4">
        <div className="grid gap-2">
          <Label>Matrícula</Label>
          <Input
            type="number"
            value={student.registration}
            aria-invalid={!!registrationError}
            onChange={(e) =>
              setStudent({ ...student, registration: Number(e.target.value) })
            }
          />
          {registrationError && (
            <p className="text-sm text-destructive">{registrationError}</p>
          )}
        </div>
        <div className="grid gap-2">
          <Label>Data de Defesa</Label>
          <Input
            type="date"
            value={student.defended_at ?? ""}
            onChange={(e) =>
              setStudent({ ...student, defended_at: e.target.value })
            }
          />
        </div>
      </div>
    </div>
  );
}

function getApiErrorMessages(error: unknown): string[] {
  if (!error) return [];

  if (typeof error === "object" && "errors" in error) {
    return (error as ApiError).errors.map((item) => item.description);
  }

  return ["Não foi possível salvar o estudante. Tente novamente."];
}
