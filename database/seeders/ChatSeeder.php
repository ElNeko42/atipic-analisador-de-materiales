<?php

namespace Database\Seeders;

use App\Models\ChatSession;
use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Database\Seeder;

class ChatSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::first();

        if (!$user) {
            $user = User::factory()->create([
                'name' => 'admin',
                'email' => 'admin@vilatec.com',
                'password' => bcrypt('@1VilaTec'),
            ]);
        }

        // --- SESSION 1: Soporte Impresora ---
        $sid1 = '9928b03fde8f734687e63fe7b95932b9';
        ChatSession::create([
            'user_id' => $user->id,
            'session_id' => $sid1,
            'title' => 'Error impresora 404 y 6060x',
            'is_pinned' => true,
        ]);

        $messages1 = [
            [
                'session_id' => $sid1,
                'message' => ['content' => "hola tengo un error 404 en mi impresora\n \n", 'additional_kwargs' => (object)[], 'response_metadata' => (object)[], 'type' => 'human'],
                'created_at' => '2026-02-25 17:41:08',
            ],
            [
                'session_id' => $sid1,
                'message' => ['content' => "{\"output\":{\"output\":\"Hola. Un error 404 es bastante inusual para una impresora, ya que suele estar relacionado con páginas web no encontradas. Para poder ayudarte mejor, ¿podrías indicarme dónde ves ese error 404 en la impresora (por ejemplo, en la pantalla, en un informe impreso, en una aplicación)? Además, ¿cuál es la marca y el modelo de tu impresora?\",\"metadata\":{\"chat_history\":{\"showYesNoButton\":false,\"references\":[{\"source\":\"brain\",\"source_id\":92},{\"source\":\"brain\",\"source_id\":91}]},\"chat_conversation\":{\"resolved\":false,\"suggestions\":[]}}}}", 'tool_calls' => [], 'invalid_tool_calls' => [], 'additional_kwargs' => (object)[], 'response_metadata' => (object)[], 'type' => 'ai'],
                'created_at' => '2026-02-25 17:41:08',
            ],
            [
                'session_id' => $sid1,
                'message' => ['content' => "y error 6060x ?\n \n", 'additional_kwargs' => (object)[], 'response_metadata' => (object)[], 'type' => 'human'],
                'created_at' => '2026-02-25 17:42:13',
            ],
            [
                'session_id' => $sid1,
                'message' => ['content' => "{\"output\":{\"output\":\"Para el error 6060x, la solución es reiniciar la impresora. Por favor, apágala, espera unos segundos y vuelve a encenderla.\\n\\n¿Se ha solucionado el problema?\",\"metadata\":{\"chat_history\":{\"showYesNoButton\":true,\"references\":[{\"source\":\"brain\",\"source_id\":89}]},\"chat_conversation\":{\"resolved\":false,\"suggestions\":[{\"context\":\"Error 6060x\",\"solution\":\"Reiniciar la impresora\"},{\"context\":\"Problemas de conexión\",\"solution\":\"Verificar cables de red o conexión Wi-Fi\"},{\"context\":\"Actualizar drivers\",\"solution\":\"Descargar e instalar los últimos drivers desde la web del fabricante\"}]}}}}", 'tool_calls' => [], 'invalid_tool_calls' => [], 'additional_kwargs' => (object)[], 'response_metadata' => (object)[], 'type' => 'ai'],
                'created_at' => '2026-02-25 17:42:13',
            ],
            [
                'session_id' => $sid1,
                'message' => ['content' => "Sí\n \n", 'additional_kwargs' => (object)[], 'response_metadata' => (object)[], 'type' => 'human'],
                'created_at' => '2026-02-25 17:42:49',
            ],
            [
                'session_id' => $sid1,
                'message' => ['content' => "{\"output\":{\"output\":\"¡Excelente! Me alegra saber que el problema se ha solucionado. Si tienes alguna otra consulta o inconveniente, no dudes en contactarme.\",\"metadata\":{\"chat_history\":{\"showYesNoButton\":false,\"references\":[]},\"chat_conversation\":{\"resolved\":true,\"suggestions\":[{\"context\":\"Mantenimiento preventivo\",\"solution\":\"Realizar limpieza periódica de la impresora para evitar acumulaciones de polvo.\"},{\"context\":\"Actualización de firmware\",\"solution\":\"Verificar si hay actualizaciones de firmware disponibles para mejorar el rendimiento y corregir errores.\"},{\"context\":\"Problemas de red\",\"solution\":\"Asegurarse de que la impresora esté conectada a una red estable y con buena señal.\"},{\"context\":\"Soporte técnico\",\"solution\":\"Contactar al soporte técnico si los problemas persisten o son recurrentes.\"}]}}}}", 'tool_calls' => [], 'invalid_tool_calls' => [], 'additional_kwargs' => (object)[], 'response_metadata' => (object)[], 'type' => 'ai'],
                'created_at' => '2026-02-25 17:42:49',
            ],
        ];

        foreach ($messages1 as $m) ChatMessage::create($m);

        // --- SESSION 2: Vacaciones ---
        $sid2 = '2f7af6e2171d5c6a0e3c3e24658b3c37';
        ChatSession::create([
            'user_id' => $user->id,
            'session_id' => $sid2,
            'title' => 'Solicitud de vacaciones',
        ]);

        ChatMessage::create([
            'session_id' => $sid2,
            'message' => ['content' => "Quiero solicitar vacaciones\n \n", 'additional_kwargs' => (object)[], 'response_metadata' => (object)[], 'type' => 'human'],
            'created_at' => '2026-02-25 10:23:28',
        ]);

        ChatMessage::create([
            'session_id' => $sid2,
            'message' => ['content' => "{\"output\":{\"output\":\"Entiendo que deseas solicitar tus vacaciones. Según la información que tengo, los empleados tienen derecho a 23 días laborables de vacaciones anuales retribuidas, o 22 días si la empresa aplica jornada intensiva o días no laborables adicionales. Las vacaciones siempre deben comenzar en un día laborable y finalizar el día inmediatamente anterior a la reincorporación al trabajo.\\n\\nPara conocer el proceso exacto y los pasos para solicitar tus vacaciones, te sugiero contactar directamente con el equipo de Recursos Humanos, ya que no tengo el procedimiento detallado para esta gestión. ¿Te gustaría que te ayude con alguna otra consulta?\",\"metadata\":{\"chat_history\":{\"showYesNoButton\":false,\"references\":[{\"source\":\"data\",\"source_id\":97}]},\"chat_conversation\":{\"incidenceResolved\":false,\"suggestions\":[{\"context\":\"Días de vacaciones\",\"solution\":\"Consulta cuántos días de vacaciones te corresponden anualmente.\"},{\"context\":\"Políticas de vacaciones\",\"solution\":\"Revisa las políticas internas sobre la planificación y disfrute de vacaciones.\"},{\"context\":\"Calendario laboral\",\"solution\":\"Verifica el calendario laboral para planificar tus días libres.\"},{\"context\":\"Beneficios de empleados\",\"solution\":\"Explora otros beneficios a los que tienes derecho como empleado.\"}]}}}}", 'tool_calls' => [], 'invalid_tool_calls' => [], 'additional_kwargs' => (object)[], 'response_metadata' => (object)[], 'type' => 'ai'],
            'created_at' => '2026-02-25 10:23:28',
        ]);

        // --- SESSION 3: Saludo ---
        $sid3 = '10ff00494494a20f6c66bfea1aaf2873';
        ChatSession::create([
            'user_id' => $user->id,
            'session_id' => $sid3,
            'title' => 'Saludo inicial',
        ]);

        ChatMessage::create([
            'session_id' => $sid3,
            'message' => ['content' => "hola\n \n", 'additional_kwargs' => (object)[], 'response_metadata' => (object)[], 'type' => 'human'],
            'created_at' => '2026-02-24 18:12:48',
        ]);

        ChatMessage::create([
            'session_id' => $sid3,
            'message' => ['content' => "{\"output\":{\"output\":\"¡Hola! Soy Iago, tu asistente de soporte técnico. ¿En qué puedo ayudarte hoy?\",\"metadata\":{\"chat_history\":{\"showYesNoButton\":false,\"references\":[]},\"chat_conversation\":{\"incidenceResolved\":false,\"suggestions\":[]}}}}", 'tool_calls' => [], 'invalid_tool_calls' => [], 'additional_kwargs' => (object)[], 'response_metadata' => (object)[], 'type' => 'ai'],
            'created_at' => '2026-02-24 18:12:48',
        ]);

        // --- SESSION 4: Análisis Linux ---
        $sid4 = '4b347886af388741dfff8dbc95d3308f';
        ChatSession::create([
            'user_id' => $user->id,
            'session_id' => $sid4,
            'title' => 'Análisis de comandos Linux',
        ]);

        ChatMessage::create([
            'session_id' => $sid4,
            'message' => ['content' => "te voy a pasar un documento para que me lo analices\n \n", 'type' => 'human'],
            'created_at' => '2026-02-24 12:33:18',
        ]);

        ChatMessage::create([
            'session_id' => $sid4,
            'message' => ['content' => "{\"output\":{\"output\":\"Claro, por favor, envíame el documento para que pueda analizarlo.\",\"metadata\":{\"chat_history\":{\"showYesNoButton\":false,\"references\":[]},\"chat_conversation\":{\"incidenceResolved\":false,\"suggestions\":[]}}}}", 'type' => 'ai'],
            'created_at' => '2026-02-24 12:33:18',
        ]);

        ChatMessage::create([
            'session_id' => $sid4,
            'message' => ['content' => "aqui lo tienes\nList of File content(s): \n [{\"data\":\"dnf -y install nano wget epel-release unzip tar\\r\\ndnf -y update\\r\\n\\r\\n## ... (Comandos de servidor Linux) ...\"}] \n", 'type' => 'human'],
            'created_at' => '2026-02-24 13:29:40',
        ]);

        ChatMessage::create([
            'session_id' => $sid4,
            'message' => ['content' => "{\"output\":{\"output\":\"Gracias por enviarme el documento. Lo he revisado y contiene una serie de comandos y configuraciones detalladas para sistemas Linux...\",\"metadata\":{\"chat_history\":{\"showYesNoButton\":false,\"references\":[]},\"chat_conversation\":{\"incidenceResolved\":false,\"suggestions\":[]}}}}", 'type' => 'ai'],
            'created_at' => '2026-02-24 13:29:40',
        ]);
    }
}
