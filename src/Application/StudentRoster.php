<?php
declare(strict_types=1);
namespace EducacionalERP\Application;

use EducacionalERP\Domain\{EnrollmentStatus,RuleViolation};

final class StudentRoster
{
    // Keep the original field IDs stable for saved report links.
    private const DEFAULT_FIELD_COUNT = 14;
    private const ADDRESS_COLUMNS = ['rua','numero','complemento','bairro','cidade','estado','cep','pais'];
    private const DETAIL_COLUMNS = ['cpf','rg','sexo','data_nascimento'];
    private const FIELDS = [
        ['aluno','ra','RA','RA'],
        ['aluno','nome','Nome','Nome'],
        ['aluno','email','Email','E-mail do aluno'],
        ['aluno','turma','Turma','Turma'],
        ['aluno','periodo','Período Letivo','Período letivo'],
        ['pai','nome','Pai','Nome do pai'],
        ['pai','email','Email Pai','E-mail do pai'],
        ['pai','telefone','Telefone Pai','Telefone do pai'],
        ['mae','nome','Mãe','Nome da mãe'],
        ['mae','email','Email Mãe','E-mail da mãe'],
        ['mae','telefone','Telefone Mãe','Telefone da mãe'],
        ['outro','nome','Outro Res','Nome de outro responsável'],
        ['outro','telefone','Telefone Outro Res','Telefone de outro responsável'],
        ['outro','email','Email Outro Res','E-mail de outro responsável'],
        ['aluno','cpf','CPF Aluno','CPF do aluno'],
        ['aluno','rg','RG Aluno','RG do aluno'],
        ['aluno','sexo','Gênero Aluno','Gênero/sexo do aluno'],
        ['aluno','data_nascimento','Nascimento Aluno','Data de nascimento do aluno'],
        ['aluno','endereco','Endereço Aluno','Endereço do aluno'],
        ['pai','cpf','CPF Pai','CPF do pai'],
        ['pai','rg','RG Pai','RG do pai'],
        ['pai','sexo','Gênero Pai','Gênero/sexo do pai'],
        ['pai','data_nascimento','Nascimento Pai','Data de nascimento do pai'],
        ['pai','endereco','Endereço Pai','Endereço do pai'],
        ['mae','cpf','CPF Mãe','CPF da mãe'],
        ['mae','rg','RG Mãe','RG da mãe'],
        ['mae','sexo','Gênero Mãe','Gênero/sexo da mãe'],
        ['mae','data_nascimento','Nascimento Mãe','Data de nascimento da mãe'],
        ['mae','endereco','Endereço Mãe','Endereço da mãe'],
        ['outro','cpf','CPF Outro Res','CPF de outro responsável'],
        ['outro','rg','RG Outro Res','RG de outro responsável'],
        ['outro','sexo','Gênero Outro Res','Gênero/sexo de outro responsável'],
        ['outro','data_nascimento','Nascimento Outro Res','Data de nascimento de outro responsável'],
        ['outro','endereco','Endereço Outro Res','Endereço de outro responsável'],
    ];
    public const STATUSES=EnrollmentStatus::LABELS+['ativa'=>'Ativa'];

    public static function statuses(mixed $value):array
    {
        if(!is_array($value)||count($value)>count(self::STATUSES))throw new RuleViolation('Situação de matrícula inválida.');
        foreach($value as $status){
            if(!is_string($status)||!isset(self::STATUSES[$status]))throw new RuleViolation('Situação de matrícula inválida.');
        }
        return array_values(array_intersect(array_keys(self::STATUSES),$value));
    }

    public static function fields(mixed $value): array
    {
        if ($value === null) return range(0, self::DEFAULT_FIELD_COUNT - 1);
        if (!is_array($value) || !$value || count($value) > count(self::FIELDS)) {
            throw new RuleViolation('Selecione ao menos um campo do relatório.');
        }
        $selected = [];
        foreach ($value as $field) {
            if ((!is_int($field) && !is_string($field)) || !isset(self::FIELDS[$field])) {
                throw new RuleViolation('Campo de relatório inválido.');
            }
            $selected[$field] = true;
        }
        $groups = self::fieldGroups(array_keys(array_intersect_key(self::FIELDS, $selected)));
        return array_merge(...array_values($groups));
    }

    public static function headings(array $fields): array
    {
        return array_map(static fn(int $field): string => self::FIELDS[$field][2], $fields);
    }

    public static function fieldLabels(): array
    {
        $labels = [];
        foreach (self::fieldGroups(array_keys(self::FIELDS)) as $group) {
            foreach ($group as $field) $labels[$field] = self::FIELDS[$field][3];
        }
        return $labels;
    }

    public static function fieldGroups(array $fields): array
    {
        $groups = ['aluno'=>[], 'pai'=>[], 'mae'=>[], 'outro'=>[]];
        foreach ($fields as $field) $groups[self::FIELDS[$field][0]][] = $field;
        return array_filter($groups);
    }

    public static function isStudentField(int $field): bool
    {
        return self::FIELDS[$field][0] === 'aluno';
    }

    public static function contactGroups(array $fields): array
    {
        $groups = self::fieldGroups($fields);
        unset($groups['aluno']);
        return array_keys($groups);
    }

    public static function personDetailColumns(array $fields, bool $forContacts): array
    {
        $keys = [];
        foreach ($fields as $field) {
            if ((!self::isStudentField($field)) === $forContacts) $keys[] = self::FIELDS[$field][1];
        }
        $columns = array_intersect(self::DETAIL_COLUMNS, $keys);
        return in_array('endereco', $keys, true) ? [...$columns, ...self::ADDRESS_COLUMNS] : array_values($columns);
    }

    /** Keep every selected contact field aligned with the same person. */
    public static function lines(array $student, array $contacts, ?array $fields = null): array
    {
        $fields ??= self::fields(null);
        $people = ['aluno' => [$student]];
        foreach (self::contactGroups($fields) as $group) {
            $people[$group] = array_values($contacts[$group] ?? []);
        }

        $lines = [];
        $count = max(array_map('count', $people));
        for ($i = 0; $i < $count; $i++) {
            $line = [];
            foreach ($fields as $field) {
                [$group, $key] = self::FIELDS[$field];
                $line[] = self::value($people[$group][$i] ?? [], $key);
            }
            if ($i === 0 || count(array_filter($line, static fn(string $cell): bool => $cell !== '')) > 0) {
                $lines[] = $line;
            }
        }
        return $lines;
    }

    private static function value(array $person, string $key): string
    {
        $value = (string)($person[$key] ?? '');
        return match ($key) {
            'endereco' => self::address($person),
            'data_nascimento' => self::birthDate($value),
            'sexo' => match ($value) {
                'M','MASCULINO' => 'Masculino',
                'F','FEMININO' => 'Feminino',
                default => $value,
            },
            default => $value,
        };
    }

    private static function address(array $person): string
    {
        $parts = [];
        foreach (self::ADDRESS_COLUMNS as $column) {
            $value = trim((string)($person[$column] ?? ''));
            if ($value === '' || ($column === 'pais' && $value === 'BR')) continue;
            $parts[] = $column === 'cep' ? 'CEP '.$value : $value;
        }
        return implode(', ', $parts);
    }

    private static function birthDate(string $value): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $date->format('d/m/Y') : '';
    }
}
