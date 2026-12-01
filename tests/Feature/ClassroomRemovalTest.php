<?php

namespace Tests\Feature;

use Tests\TestCase;

class ClassroomRemovalTest extends TestCase
{
    public function test_removed_classroom_and_group_room_routes_return_not_found(): void
    {
        $this->get('/student/classrooms/1/groups')->assertNotFound();
        $this->get('/student/group-rooms/1')->assertNotFound();
        $this->get('/instructor/classrooms')->assertNotFound();
    }
}
