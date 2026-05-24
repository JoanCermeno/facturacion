<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Resources\UserResource\RelationManagers;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Filament\Tables\Columns\TextColumn;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';



    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                //
                Forms\Components\TextInput::make('name')
                ->required()
                ->label('Nombre del Usuario'),
            Forms\Components\TextInput::make('email')
                ->email()
                ->required()
                ->label('Correo Electrónico'),
            Forms\Components\TextInput::make('password')
                ->password()
                ->required()
                ->hiddenOn('edit')  
                ->dehydrateStateUsing(fn ($state) => bcrypt($state)) // <--- ESTO ES LA CLAVE
                ->label('Contraseña'),
            Forms\Components\Select::make('role')
                ->options([
                    'admin' => 'Administrador',
                    'cashier' => 'Cajero',
                ])
                ->required(),
            Forms\Components\Select::make('companies_id')
                ->relationship('company', 'name')
                ->required()
                ->label('Empresa'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                //
                TextColumn::make('name')
                ->label('Nombre')
                ->searchable()
                ->sortable(),
            
            TextColumn::make('email')
                ->label('Correo')
                ->searchable(),

            // Aquí conectamos con la relación "company" de tu modelo
            TextColumn::make('company.name')
                ->label('Empresa')
                ->searchable()
                ->sortable(),

            TextColumn::make('role')
                ->label('Rol')
                ->badge()
                ->color(fn (string $state): string => match ($state) {
                    'admin' => 'danger',
                    'cashier' => 'success',
                    default => 'gray',
                }),
        ])
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
